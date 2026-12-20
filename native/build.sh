#!/usr/bin/env bash
# Builds libswe.so from the official Swiss Ephemeris sources, pinned to one release.
# The package loads libswe.so through FFI and never runs swetest.
#
# Usage: native/build.sh [--with-swetest] [install_dir]
#   install_dir defaults to <package>/build/native (git-ignored, for development).
#   In production pass a stable directory, e.g. /usr/local/lib/swisseph.
#   --with-swetest also builds swetest, the reference the package's own test suite compares
#   results with (from the same sources and flags, so both come from the same library version).
set -euo pipefail

WITH_SWETEST=0
if [ "${1:-}" = "--with-swetest" ]; then
    WITH_SWETEST=1
    shift
fi
case "${1:-}" in
    -*) echo "build.sh: unknown option $1 (usage: native/build.sh [--with-swetest] [install_dir])" >&2; exit 2 ;;
esac

# The pinned release and the commit its tag points at: a tag moved upstream (or a mirror's) fails
# the build. A custom SWISSEPH_TAG is an explicit opt-out of the commit check.
PINNED_TAG="v2.10.04"
PINNED_COMMIT="06678c788c5e944fae05c808113d55b88ece3733"

SWISSEPH_TAG="${SWISSEPH_TAG:-$PINNED_TAG}"
SWISSEPH_REPO="${SWISSEPH_REPO:-https://github.com/aloistr/swisseph.git}"
DEST="${1:-$(cd "$(dirname "$0")/.." && pwd)/build/native}"

TMP="$(mktemp -d)"
trap 'rm -rf "$TMP"' EXIT

# Fetch exactly the tag, not `clone --depth 1 --branch`: with an annotated tag that prints
# "warning: refs/tags/<tag> <sha> is not a commit!" (the shallow clone records the tag object
# where it expects a commit). The checkout peels the tag to its commit.
git init --quiet "$TMP/swisseph"
git -C "$TMP/swisseph" fetch --quiet --depth 1 "$SWISSEPH_REPO" "refs/tags/$SWISSEPH_TAG:refs/tags/$SWISSEPH_TAG"
git -C "$TMP/swisseph" -c advice.detachedHead=false checkout --quiet "refs/tags/$SWISSEPH_TAG^{commit}"
HEAD_COMMIT="$(git -C "$TMP/swisseph" rev-parse HEAD)"
if [ "$SWISSEPH_TAG" = "$PINNED_TAG" ] && [ "$HEAD_COMMIT" != "$PINNED_COMMIT" ]; then
    echo "build.sh: tag $PINNED_TAG of $SWISSEPH_REPO is commit $HEAD_COMMIT, expected $PINNED_COMMIT" >&2
    exit 1
fi
# Upstream's Makefile compiles without optimization (-g -Wall -fPIC); -O2 roughly halves the
# computation time. With --with-swetest both binaries get the same flags, so they stay bit-for-bit
# comparable.
SWISSEPH_CFLAGS="${SWISSEPH_CFLAGS:--O2 -g -Wall -fPIC}"
TARGETS=(libswe.so)
[ "$WITH_SWETEST" = 1 ] && TARGETS+=(swetests)
make -C "$TMP/swisseph" --quiet -j"$(nproc 2>/dev/null || echo 2)" CFLAGS="$SWISSEPH_CFLAGS" "${TARGETS[@]}"

mkdir -p "$DEST"
cp "$TMP/swisseph/libswe.so" "$DEST/"
if [ "$WITH_SWETEST" = 1 ]; then
    cp "$TMP/swisseph/swetests" "$DEST/swetest"   # statically linked: no LD_LIBRARY_PATH needed
fi
echo "$SWISSEPH_TAG" > "$DEST/VERSION"

echo "Built Swiss Ephemeris $SWISSEPH_TAG into $DEST"
echo "build.sh fetches no ephemeris files (.se1): php artisan swisseph:install downloads them, or point swisseph.ephemeris_dir at your ephe directory."
