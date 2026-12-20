# Environment variables

Every key of `config/swisseph.php` reads one of these variables. Booleans accept `true`/`false`, `1`/`0`,
`yes`/`no` and `on`/`off`.

```dotenv
# libswe.so (built with native/build.sh or php artisan swisseph:install --with-library).
# Unset: use the library preloaded by native/preload.php (opcache.preload).
SWISSEPH_LIBRARY=/usr/local/lib/swisseph/libswe.so

# Directory of the ephemeris files (.se1, sefstars.txt, seasnam.txt, seorbel.txt, a JPL file).
# Default: base_path('swisseph/ephe')
SWISSEPH_EPHEMERIS_DIR=/var/lib/swisseph/ephe

# Ephemeris: swiss (default, the .se1 files) | jpl (a JPL DE file) | moshier (built in, no files, less precise)
SWISSEPH_EPHEMERIS=swiss

# The JPL file looked up in SWISSEPH_EPHEMERIS_DIR when SWISSEPH_EPHEMERIS=jpl. Default: de441.eph
SWISSEPH_JPL_FILE=de441.eph

# Corrections, all false by default (= apparent positions in the ecliptic of date).
# true + true gives the 0.x results (true positions without nutation).
SWISSEPH_TRUE_POSITIONS=false
SWISSEPH_NO_NUTATION=false        # the 0.x value "nonut" also means true
SWISSEPH_J2000=false
SWISSEPH_ICRS=false
SWISSEPH_NO_ABERRATION=false
SWISSEPH_NO_DEFLECTION=false

# House system of houses() without an argument (HouseSystems letter; unknown letters throw). Default: P (Placidus)
SWISSEPH_HOUSESYSTEM=P

# When the library falls back to a less precise ephemeris (a missing .se1 or JPL file):
# log (default: one warning per distinct message per process) | throw (EphemerisFallbackException);
# any other value throws InvalidArgumentException
SWISSEPH_ON_FALLBACK=log

# Seconds per calculation (0 = no limit), checked between library calls; time spent by the
# consumer of cursor() between frames does not count. Default: 10
SWISSEPH_TIMEOUT=10
```

Removed in 1.0 (see [UPGRADE.md](../UPGRADE.md)): `SWISSEPH_EXECUTABLE`, `SWISSEPH_EPHEMERIS_TYPE` (use
`SWISSEPH_EPHEMERIS`), and `SWISSEPH_ENGINE` from the unreleased FFI branch.

## Test suite

The package's own tests read these (defaults under `build/`, filled by `native/build.sh --with-swetest`):

```dotenv
SWISSEPH_TEST_LIBRARY=build/native/libswe.so
SWISSEPH_TEST_EPHE=build/ephe
SWISSEPH_TEST_SWETEST=build/native/swetest
```

`benchmarks/positions.php` reads `SWISSEPH_BENCH_LIBRARY` and `SWISSEPH_BENCH_EPHE` (same defaults).
