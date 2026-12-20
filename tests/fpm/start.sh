#!/usr/bin/env bash
# Container entrypoint for tests/fpm/run.sh: writes the scenario's php.ini, starts the PHP-FPM master
# (as root or as www-data) and nginx, then stays up. Scenario settings arrive as environment variables:
#   SWE_FFI_ENABLE    ffi.enable (preload | 1)
#   SWE_PRELOAD       1: opcache.preload=/pkg/native/preload.php
#   SWE_PRELOAD_USER  opcache.preload_user (empty: not set)
#   SWE_MASTER_USER   root | www-data (the user the FPM master runs as)
#   SWE_FFI_PRELOAD   1: ffi.preload of a copy of src/Native/sweph.h naming /opt/swe/libswe.so
#   SWE_DEFAULT_LIB   1: install the library at /usr/local/lib/libswe.so (native/preload.php's default)
#   SWISSEPH_LIBRARY  passed to the FPM master (and, through the image's clear_env=no, to the workers)
#   SWE_APP_LIBRARY   the app's own swisseph.library (stands for the line in Laravel's .env)
#   SWE_CLEAR_ENV     1: clear_env=yes (FPM's default; the image's docker.conf sets no)
set -u

ini=/usr/local/etc/php/conf.d/zz-swe.ini
{
    echo "ffi.enable=${SWE_FFI_ENABLE:-preload}"
    echo "opcache.enable=1"
    echo "opcache.enable_cli=0"
    echo "opcache.validate_timestamps=0"
    echo "display_errors=0"
    echo "log_errors=1"
    if [ "${SWE_PRELOAD:-0}" = 1 ]; then echo "opcache.preload=/pkg/native/preload.php"; fi
    if [ -n "${SWE_PRELOAD_USER:-}" ]; then echo "opcache.preload_user=${SWE_PRELOAD_USER}"; fi
    if [ "${SWE_FFI_PRELOAD:-0}" = 1 ]; then
        sed 's#"libswe.so"#"/opt/swe/libswe.so"#' /pkg/src/Native/sweph.h > /usr/local/etc/php/sweph.h
        echo "ffi.preload=/usr/local/etc/php/sweph.h"
    fi
} > "$ini"

if [ "${SWE_DEFAULT_LIB:-0}" = 1 ]; then cp /opt/swe/libswe.so /usr/local/lib/libswe.so; fi

# The app's Laravel skeleton (Testbench's) needs a writable bootstrap/cache and storage.
cp -r /pkg/vendor/orchestra/testbench-core/laravel /srv/laravel
chown -R www-data:www-data /srv/laravel

mkdir -p /etc/swe-app
printf '%s' "${SWE_APP_LIBRARY:-}" > /etc/swe-app/library
unset SWE_APP_LIBRARY
if [ -z "${SWISSEPH_LIBRARY:-}" ]; then unset SWISSEPH_LIBRARY; fi # an empty value would shadow the app's

# pm.max_children above ab's concurrency, so the load step measures the package, not the queue.
printf '[www]\npm.max_children = 24\n' > /usr/local/etc/php-fpm.d/zz-swe.conf
if [ "${SWE_CLEAR_ENV:-0}" = 1 ]; then echo 'clear_env = yes' >> /usr/local/etc/php-fpm.d/zz-swe.conf; fi

touch /var/log/fpm.log
if [ "${SWE_MASTER_USER:-root}" = root ]; then
    php-fpm -F > /var/log/fpm.log 2>&1 &
else
    chown www-data /var/log/fpm.log
    runuser -u www-data -m -- php-fpm -F > /var/log/fpm.log 2>&1 &
fi
nginx
exec sleep infinity
