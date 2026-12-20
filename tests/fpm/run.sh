#!/usr/bin/env bash
# Real PHP-FPM + nginx check of the runtime setups the README documents (php:8.4-fpm, libswe.so built
# inside the image by native/build.sh). Each scenario starts a fresh container with its own php.ini,
# requests the Sun's longitude for 2026-12-20 11:00 UT through the package's facade and compares the
# HTTP status and the value. The package checkout (with its vendor/) is mounted read-only at /pkg.
#
# Usage: tests/fpm/run.sh [scenario ...]   (default: all)
# Needs docker (with BuildKit), the package's vendor/ (composer install) and the ephemeris files
# (SWISSEPH_TEST_EPHE, default build/ephe; the v2.10.04 sepl_18.se1 and semo_18.se1).
#   SWISSEPH_FPM_IMAGE       image tag (default laravel-swisseph-fpm)
#   SWISSEPH_FPM_SKIP_BUILD  1: use the image as it is (CI builds it with its layer cache)
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
IMAGE="${SWISSEPH_FPM_IMAGE:-laravel-swisseph-fpm}"
EPHE="${SWISSEPH_TEST_EPHE:-$ROOT/build/ephe}"
[ -d "$EPHE" ] || { echo "run.sh: no ephemeris directory $EPHE (SWISSEPH_TEST_EPHE)" >&2; exit 2; }
EPHE="$(cd "$EPHE" && pwd)" # docker --volume needs an absolute path
EXPECTED_SUN='268.5648338630943'
FAILED=0
SUMMARY=()

# Containers are named swe-fpm-<scenario>-<pid of this script>; start() runs in a subshell.
cleanup() {
    local left
    left=$(docker ps -aq --filter "name=^swe-fpm-.*-$$\$")
    if [ -n "$left" ]; then docker rm -f $left > /dev/null 2>&1 || true; fi
}
trap cleanup EXIT
trap 'exit 130' INT TERM

[ -f "$ROOT/vendor/autoload.php" ] || { echo "run.sh: $ROOT/vendor is missing (composer install)" >&2; exit 2; }
[ -f "$EPHE/sepl_18.se1" ] || { echo "run.sh: no sepl_18.se1 in $EPHE (SWISSEPH_TEST_EPHE)" >&2; exit 2; }
# The expected value comes from the v2.10.04 files (resources/ephemeris-manifest.json); other
# releases of sepl_18.se1 move the Sun by about 1e-7 degrees.
if ! grep -q "\"$(git hash-object "$EPHE/sepl_18.se1")\"" "$ROOT/resources/ephemeris-manifest.json"; then
    echo "run.sh: $EPHE/sepl_18.se1 is not the v2.10.04 file (swisseph:install or the tag's ephe/)" >&2
    exit 2
fi

if [ "${SWISSEPH_FPM_SKIP_BUILD:-0}" != 1 ]; then
    docker build --quiet --tag "$IMAGE" --build-context native="$ROOT/native" "$ROOT/tests/fpm" > /dev/null
fi

# start NAME VAR=VALUE...: a container for one scenario; prints its name once PHP-FPM has started
# (or died: its log then shows why) and nginx answers. Never fails: request() reports what follows.
start() {
    local name="swe-fpm-$1-$$" args=()
    shift
    for kv in "$@"; do args+=(--env "$kv"); done
    docker run --detach --name "$name" \
        --volume "$ROOT:/pkg:ro" --volume "$EPHE:/ephe:ro" --volume "$ROOT/tests/fpm/app:/srv/app:ro" \
        "${args[@]}" "$IMAGE" swe-start > /dev/null || echo "run.sh: docker run $name failed" >&2
    for _ in $(seq 300); do
        if docker exec "$name" sh -c 'grep -qE "ready to handle connections|Fatal" /var/log/fpm.log && curl -s -o /dev/null http://127.0.0.1:8080/' 2> /dev/null; then
            echo "$name"
            return
        fi
        sleep 0.1
    done
    echo "run.sh: $name not ready after 30 s" >&2
    echo "$name"
}

# request CONTAINER: "<status> <body>" of GET /, or "000 <why>" when there is no answer.
request() {
    local out
    out=$(docker exec "$1" sh -c 'body=$(curl -s -m 10 -w "\n%{http_code}" http://127.0.0.1:8080/); echo "$body" | tail -n1; echo "$body" | sed "\$d"' | paste -sd' ') \
        || out="000 docker exec failed"
    echo "${out:-000 no response}"
}

record() { # record RESULT ID DESCRIPTION DETAIL
    SUMMARY+=("$(printf '%-4s %-3s %-62s %s' "$1" "$2" "$3" "$4")")
    if [ "$1" != PASS ]; then FAILED=1; fi
}

fpm_log_problems() {
    # "cannot preload": Loader::preload() warned (the preload_user refusal must stay silent).
    docker exec "$1" grep -iE 'fatal|segfault|SIGSEGV|exited on signal|uncaught|cannot preload' /var/log/fpm.log 2> /dev/null || true
}

# expect_sun ID DESCRIPTION PRELOADED(true|false) VAR=VALUE...
expect_sun() {
    local id=$1 description=$2 preloaded=$3 c response status body problems
    shift 3
    c=$(start "$id" "$@")
    response=$(request "$c")
    status=${response%% *}
    body=${response#* }
    problems=$(fpm_log_problems "$c")
    if [ "$status" = 200 ] && [[ $body == *"\"sun\":$EXPECTED_SUN,"* ]] && [[ $body == *"\"preloaded\":$preloaded,"* ]] && [ -z "$problems" ]; then
        record PASS "$id" "$description" "$status $body"
        if [ "${LOAD:-0}" = 1 ]; then load "$id" "$c"; fi
    else
        record FAIL "$id" "$description" "$status $body"
        echo "--- $id: php-fpm log" >&2
        docker exec "$c" tail -n 20 /var/log/fpm.log >&2 || true
    fi
    docker rm -f "$c" > /dev/null
}

# expect_error ID DESCRIPTION NEEDLE VAR=VALUE...: a 500 with FfiUnavailableException naming NEEDLE.
expect_error() {
    local id=$1 description=$2 needle=$3 c response status body problems
    shift 3
    c=$(start "$id" "$@")
    response=$(request "$c")
    status=${response%% *}
    body=${response#* }
    problems=$(fpm_log_problems "$c")
    if [ "$status" = 500 ] && [[ $body == *FfiUnavailableException* ]] && [[ $body == *"$needle"* ]] && [ -z "$problems" ]; then
        record PASS "$id" "$description" "$status $body"
    else
        record FAIL "$id" "$description" "$status $body $problems"
    fi
    docker rm -f "$c" > /dev/null
}

# load ID CONTAINER: 50 sequential requests, then ab -n 400 -c 20; every response the same 200.
load() {
    local id=$1 c=$2 sequential ab problems
    sequential=$(docker exec "$c" sh -c 'for i in $(seq 50); do curl -s -m 10 -w " %{http_code}\n" http://127.0.0.1:8080/; done | sort | uniq -c') || true
    ab=$(docker exec "$c" ab -q -n 400 -c 20 http://127.0.0.1:8080/ 2>&1 | grep -E 'Complete requests|Failed requests|Non-2xx|Requests per second' | tr -s ' ' | paste -sd';') || true
    problems=$(fpm_log_problems "$c")
    if [ "$(echo "$sequential" | wc -l)" = 1 ] && [[ $sequential == *"\"sun\":$EXPECTED_SUN,"*" 200" ]] \
        && [[ $ab == *"Complete requests: 400"* ]] && [[ $ab == *"Failed requests: 0"* ]] && [[ $ab != *Non-2xx* ]] && [ -z "$problems" ]; then
        record PASS "$id+" "  load: 50 sequential + ab -n 400 -c 20" "$ab"
    else
        record FAIL "$id+" "  load: 50 sequential + ab -n 400 -c 20" "$(echo "$sequential" | paste -sd'|') $ab $problems"
    fi
}

scenario() {
    case $1 in
        a) LOAD=1 expect_sun a 'root master, preload_user, SWISSEPH_LIBRARY in the master env' false \
            SWE_PRELOAD=1 SWE_PRELOAD_USER=www-data SWISSEPH_LIBRARY=/opt/swe/libswe.so ;;
        a2) expect_sun a2 'root master, preload_user, /usr/local/lib/libswe.so, app config' false \
            SWE_PRELOAD=1 SWE_PRELOAD_USER=www-data SWE_DEFAULT_LIB=1 SWE_APP_LIBRARY=/usr/local/lib/libswe.so ;;
        b) expect_sun b 'root master, preload_user, library only in the app config' false \
            SWE_PRELOAD=1 SWE_PRELOAD_USER=www-data SWE_APP_LIBRARY=/opt/swe/libswe.so ;;
        c) LOAD=1 expect_sun c 'www-data master, no preload_user, SWISSEPH_LIBRARY in master env' true \
            SWE_PRELOAD=1 SWE_MASTER_USER=www-data SWISSEPH_LIBRARY=/opt/swe/libswe.so ;;
        d) expect_sun d 'ffi.enable=1, no opcache.preload, library in the app config' false \
            SWE_FFI_ENABLE=1 SWE_APP_LIBRARY=/opt/swe/libswe.so ;;
        e) expect_error e 'ffi.enable=preload without opcache.preload: clear error' 'native/preload.php' \
            SWE_APP_LIBRARY=/opt/swe/libswe.so ;;
        f) expect_sun f 'root master, preload_user, ffi.preload of the header' true \
            SWE_PRELOAD=1 SWE_PRELOAD_USER=www-data SWE_FFI_PRELOAD=1 ;;
        g) expect_error g 'root master, preload_user, clear_env=yes, master env only: clear error' 'opcache.preload_user' \
            SWE_PRELOAD=1 SWE_PRELOAD_USER=www-data SWE_CLEAR_ENV=1 SWISSEPH_LIBRARY=/opt/swe/libswe.so ;;
        *) echo "run.sh: unknown scenario $1 (a a2 b c d e f g)" >&2; exit 2 ;;
    esac
}

for s in "${@:-a a2 b c d e f g}"; do
    for one in $s; do scenario "$one"; done
done

echo "PHP-FPM scenarios (expected Sun $EXPECTED_SUN):"
printf '%s\n' "${SUMMARY[@]}"
exit $FAILED
