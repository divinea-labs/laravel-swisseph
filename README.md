# Laravel Swisseph

[![Latest Version on Packagist](https://img.shields.io/packagist/v/divinea-labs/laravel-swisseph.svg?style=flat-square)](https://packagist.org/packages/divinea-labs/laravel-swisseph)
[![GitHub Tests Action Status](https://img.shields.io/github/actions/workflow/status/divinea-labs/laravel-swisseph/run-tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/divinea-labs/laravel-swisseph/actions?query=workflow%3Arun-tests+branch%3Amain)
[![GitHub Code Style Action Status](https://img.shields.io/github/actions/workflow/status/divinea-labs/laravel-swisseph/fix-php-code-style-issues.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/divinea-labs/laravel-swisseph/actions?query=workflow%3A"Fix+PHP+code+style+issues"+branch%3Amain)
[![Total Downloads](https://img.shields.io/packagist/dt/divinea-labs/laravel-swisseph.svg?style=flat-square)](https://packagist.org/packages/divinea-labs/laravel-swisseph)

A Laravel package for the **Swiss Ephemeris** C library. It calls the library in-process through PHP FFI and
returns typed, full-precision PHP objects: planetary positions and houses, rise and set times, meridian
transits, eclipses, occultations, heliacal events, orbital elements and longitude crossings.

- Every number comes straight from the library as a `float`. No text is formatted or parsed in between.
- One fluent builder per calculation, with requests expressed by meaning (`with(Section::EQUATORIAL)`),
  not by command-line letters.
- Library errors and timeouts become exceptions. Silent substitutions (a missing ephemeris file, a house
  system the library replaced) are reported.
- Safe in long-running workers: the library state is set explicitly for every calculation.

Upgrading from 0.x? Read [UPGRADE.md](UPGRADE.md): 1.0 is a rewrite of the public API.

## Contents

- [Requirements](#requirements)
- [Installation](#installation)
- [Runtime setup](#runtime-setup)
- [Configuration](#configuration)
- [Conventions: dates, coordinates, units](#conventions-dates-coordinates-units)
- [Positions](#positions)
- [House position of any point](#house-position-of-any-point)
- [Crossings](#crossings)
- [Rise and set](#rise-and-set)
- [Meridian transits](#meridian-transits)
- [Eclipses](#eclipses)
- [Occultations](#occultations)
- [Heliacal events](#heliacal-events)
- [Orbital elements](#orbital-elements)
- [Errors, timeout and ephemeris fallback](#errors-timeout-and-ephemeris-fallback)
- [Serialisation](#serialisation)
- [Testing](#testing)

## Requirements

- PHP **8.3** or **8.4** with **`ext-ffi`**
- Laravel **12.x** or **13.x**
- Linux (macOS works for single-threaded runtimes only; Windows is not supported)
- `libswe.so` built from the Swiss Ephemeris sources at the pinned release **v2.10.04**
  (`native/build.sh` or `php artisan swisseph:install --with-library` builds it)
- The ephemeris data files (`.se1`, `sefstars.txt`, …) for the years and bodies you compute

## Installation

```bash
composer require divinea-labs/laravel-swisseph
php artisan vendor:publish --tag="laravel-swisseph-config"
php artisan swisseph:install
```

Run on a terminal (stdin a TTY) without options, `swisseph:install` asks:

1. the years to cover: 1800–2399 (the default), every year of the release, or a range of your own;
2. the extras: numbered asteroids, the planetary-moon files and a JPL ephemeris (none, de440 or de441), each
   with its download size;
3. when no library can be loaded yet (neither `SWISSEPH_LIBRARY` nor a preloaded one), whether to build
   `libswe.so` now (needs `git`, `make` and a C compiler);
4. after a build, whether to write `SWISSEPH_LIBRARY` into the app's `.env` (default yes).

It downloads the ephemeris files into `swisseph.ephemeris_dir` (default `base_path('swisseph/ephe')`), builds the
library into a `lib` directory next to it (or the directory of `SWISSEPH_LIBRARY`), and ends with
`swisseph:check`, which already uses the library it just built. In `.env` it replaces an existing
`SWISSEPH_LIBRARY` line (keeping an `export ` prefix; later duplicates are removed) or appends one, and leaves
every other byte as it was. It never creates a `.env`: an app without one is configured through its real
environment, so the command prints the line to set there instead; it prints the line too when `.env` cannot be
written. When `SWISSEPH_LIBRARY` is also set in the process environment, that value wins over `.env` and the
command says so, whether it writes the line or only prints it. With a cached configuration, run `php artisan config:cache` afterwards.

With any selection option (below) the command takes its choices from the options; on a terminal it still confirms
de441 and writing `.env`. With `--no-interaction`, or when stdin is not a terminal (CI, Composer scripts,
`docker run` without `-t`, a pipe), it asks nothing, downloads the default files unless options say otherwise,
builds only with `--with-library` and writes `.env` only with `--write-env`, as in a deploy script:

```bash
php artisan swisseph:install --with-library --write-env --no-interaction
```

To configure the paths by hand:

```dotenv
SWISSEPH_LIBRARY=/path/to/lib/libswe.so
SWISSEPH_EPHEMERIS_DIR=/path/to/ephe
```

Then verify the setup at any time:

```bash
php artisan swisseph:check
```

It reports whether `ext-ffi` is loaded (and the `ffi.enable` mode), where the library is loaded from, its version
(with a warning when it is not 2.10.04), and whether the 1800–2399 ephemeris files (and the JPL file, when
configured) are present. It exits non-zero when the library cannot be loaded or one of these files is missing.
It also warns when `sefstars.txt` (fixed stars) or `seasnam.txt` (asteroid names) is missing, and, with JPL,
reminds that asteroids and fixed stars still need their own files. A check that
passes in the CLI can still fail under PHP-FPM: see [Runtime setup](#runtime-setup).

### `swisseph:install`

| Option | What it does |
|---|---|
| *(none)* | On a terminal: asks (see above). With `--no-interaction`: the planet, Moon and main-asteroid files for 1800–2399 (`sepl_18.se1`, `semo_18.se1`, `seas_18.se1`) and the catalogues `sefstars.txt`, `seasnam.txt`, `seorbel.txt`, which every selection includes. |
| `--from=YEAR --to=YEAR` | The 600-year files covering these years instead (BCE in astronomical numbering, e.g. `--from=-600`). |
| `--all` | Every planet, Moon and main-asteroid file of the release (13 200 BCE to 17 000 CE). |
| `--asteroids=433,136199` | Numbered asteroid files. |
| `--moons` | The planetary-moon files (`sat/`, about 210 MB). |
| `--jpl=de440` / `--jpl=de441` | A JPL ephemeris (de440: 98 MB, 1550–2650; de441: 2.6 GB, 13 000 BCE–17 000 CE, asks for confirmation). |
| `--with-library` | Runs `native/build.sh` (needs `git`, `make` and a C compiler) into the directory of `SWISSEPH_LIBRARY`, else a `lib` directory next to the ephemeris directory. |
| `--write-env` | After a successful `--with-library` build, writes `SWISSEPH_LIBRARY` into `.env` without asking (needed for that under `--no-interaction` or without a terminal). |
| `--force` | Downloads files again even when present. |

The command is idempotent: files already present with the expected size are skipped. It never runs from
Composer hooks. Sources and verification:

- **Planet, Moon and main-asteroid files, catalogues, moons**: the official repository
  [aloistr/swisseph](https://github.com/aloistr/swisseph) at tag `v2.10.04`. Upstream publishes no checksum list,
  so the package ships `resources/ephemeris-manifest.json` with the size and git blob SHA-1 of every file at that
  tag; each download is checked against both.
- **Numbered asteroids**: `https://ephe.scryr.io/ephe/astN/` (N = number ÷ 1000), the archive Astrodienst's
  download page links to. The short file (`se00433s.se1`, 1500–2099) is fetched when the years you asked for lie
  inside 1500–2099, otherwise the long one (`se00433.se1`, 3000 BCE–3000 CE). No checksums are published there:
  the size must match the `Content-Length`.
- **JPL ephemerides**: NASA JPL (`ssd.jpl.nasa.gov`), checked by size and stored as `de440.eph` / `de441.eph`.

Downloads go to a temporary file in the target directory and are renamed only after the checks pass, so a
failed or interrupted download never leaves a partial file. A transfer that stalls (below 1 KB/s for 60 s) is
aborted.

To build the library yourself:

```bash
vendor/divinea-labs/laravel-swisseph/native/build.sh /usr/local/lib/swisseph
```

It fetches the official sources at the tag `v2.10.04` (override with `SWISSEPH_TAG`, a tag name), compiles with `-O2` and installs
`libswe.so` (and `swetest`, which the package uses only in its own test suite).

## Runtime setup

PHP's default `ffi.enable=preload` allows the FFI API from any code in the CLI, but in every other SAPI (PHP-FPM,
Apache's mod_php, `php -S` and so `php artisan serve`) only from code that `opcache.preload` compiled.
Outside the CLI you need one of:

- **Preloading** (keeps the default `ffi.enable=preload`). In the `php.ini` of the server:

  ```ini
  opcache.enable=1
  opcache.preload=/var/www/app/vendor/divinea-labs/laravel-swisseph/native/preload.php
  ; required only when the PHP master process runs as root
  opcache.preload_user=www-data
  ```

  `native/preload.php` needs neither Laravel nor Composer. It preloads the package's FFI classes
  (`Native\Loader`, `Native\SwissEph`), which is what `ffi.enable=preload` requires. Preloading the library itself
  is optional:

  - With a PHP master that does not run as root, it also preloads the library named by `SWISSEPH_LIBRARY` in the
    master's own environment (e.g. systemd's `Environment=`; preloading runs before Laravel's `.env` or a pool's
    `env[…]` is applied), or `/usr/local/lib/libswe.so` when the master has no such variable and the file exists.
  - With a root master and `opcache.preload_user`, PHP preloads in a child process in which it forbids
    `FFI::load()`, so the library is not preloaded. PHP still starts.

  Without a preloaded library, the preloaded classes load the library from Laravel's `swisseph.library`
  (`SWISSEPH_LIBRARY` in `.env`) with `FFI::cdef()`. Under PHP-FPM this happens once per request (about 0.1 ms),
  because the classes' cached handle lasts one request. So with `opcache.preload_user`, set `SWISSEPH_LIBRARY` in
  `.env`. A variable that is only in the master's environment reaches the workers only when the pool keeps it
  (`clear_env = no`, as in the official Docker image).

  To preload the library under `opcache.preload_user` anyway, PHP's own `ffi.preload` works, because PHP loads it
  in the master before it switches users. Point it at a copy of the package's header whose `FFI_LIB` is the
  library's absolute path, and regenerate the copy after updating the package:

  ```bash
  sed 's#"libswe.so"#"/usr/local/lib/swisseph/libswe.so"#' \
      vendor/divinea-labs/laravel-swisseph/src/Native/sweph.h > /usr/local/etc/php/sweph.h
  ```

  ```ini
  ffi.preload=/usr/local/etc/php/sweph.h
  ```

  Keep `opcache.preload` of `native/preload.php` as well, because the classes that call FFI must still be
  preloaded, and leave `SWISSEPH_LIBRARY` out of the master's environment. Restart PHP after updating the package:
  preloaded code stays in memory until then.
- **`ffi.enable=1`**: the FFI API is allowed everywhere, and nothing needs preloading. Under PHP-FPM each request
  loads `swisseph.library` (`SWISSEPH_LIBRARY` in `.env`) with `FFI::cdef()`, as above. Any PHP code on the server
  may then call FFI.

| Runtime | What to configure |
|---|---|
| Queue workers, Horizon, Artisan (CLI) | Nothing beyond `SWISSEPH_LIBRARY`. |
| Octane with Swoole or RoadRunner (CLI workers) | Nothing beyond `SWISSEPH_LIBRARY`. |
| PHP-FPM | Preloading as above, or `ffi.enable=1`. |
| `php artisan serve` (local development) | `ffi.enable=1` in the `php.ini` it reads: it starts `php -S` without passing on `-d` options. |

With neither, the first calculation throws `DivineaLabs\Swisseph\Native\FfiUnavailableException` with the
reason. When an existing library is configured, the message names `ffi.enable` and `native/preload.php`. The
service provider does not probe the library at boot. `php artisan swisseph:check` runs in the CLI, so it cannot
tell whether your web server is set up.

A preloaded library, from `native/preload.php` or `ffi.preload`, wins over Laravel's `swisseph.library`; leaving
`swisseph.library` empty means "use the preloaded one". With a non-root master, an existing
`/usr/local/lib/libswe.so` is preloaded even when the master has no `SWISSEPH_LIBRARY` variable, and then silently
replaces the library set in `.env`. `swisseph:check` cannot see that either. (With a root master and
`opcache.preload_user` nothing is preloaded, so `.env` applies.)

**Verified on PHP-FPM.** `tests/fpm/run.sh` (also the `fpm` job of the `native` CI workflow) runs on
`php:8.4-fpm` with nginx and a `libswe.so` built in the image by `native/build.sh`. It requests the Sun's position through the facade in these setups, each expecting
HTTP 200 and the same longitude:

- a root master with `opcache.preload_user`, with `SWISSEPH_LIBRARY` in the master's environment, in `.env` only,
  or as `/usr/local/lib/libswe.so`;
- a non-root master without `opcache.preload_user` (library preloaded);
- `opcache.preload_user` with `ffi.preload` (library preloaded);
- `ffi.enable=1`.

It also checks that `ffi.enable=preload` without `opcache.preload`, and `opcache.preload_user` with
`clear_env = yes` and no `.env` entry, answer HTTP 500 with an `FfiUnavailableException` that names the fix. The
root and non-root preloading setups also serve 450 requests (20 concurrent) without an error.

Long-running workers are safe: the services are stateless singletons and set all Swiss Ephemeris state
(ephemeris path, JPL file, sidereal mode, observer position) at the start of each calculation, reading the
results before anything else can run. On Linux the library keeps that state per thread, so threads do not share
it; Swoole coroutines are safe because a calculation never yields. On macOS the library state is
process-wide, so threaded runtimes are not supported there.

### License note

Swiss Ephemeris is dual-licensed: AGPL-3.0 or the Astrodienst commercial license. The library is loaded into your
PHP process. If you run it as a network service under the AGPL, users must be able to obtain the complete source
of your application; otherwise you need the commercial license. The ephemeris files are never bundled with this
package. This package itself is MIT.

## Configuration

`config/swisseph.php` (every key has an environment variable; see [docs/env.md](docs/env.md)):

| Key | Env | Default | Meaning |
|---|---|---|---|
| `library` | `SWISSEPH_LIBRARY` | `null` | Path to `libswe.so`; `null` = the preloaded library. |
| `ephemeris_dir` | `SWISSEPH_EPHEMERIS_DIR` | `base_path('swisseph/ephe')` | Directory of the `.se1` files and catalogues. |
| `ephemeris` | `SWISSEPH_EPHEMERIS` | `swiss` | `swiss` (the `.se1` files), `jpl` (a JPL DE file) or `moshier` (built in, no files, less precise). |
| `jpl_file` | `SWISSEPH_JPL_FILE` | `de441.eph` | The JPL file looked up in `ephemeris_dir` when `ephemeris` is `jpl`. |
| `calculation.*` | `SWISSEPH_TRUE_POSITIONS`, `SWISSEPH_NO_NUTATION`, `SWISSEPH_J2000`, `SWISSEPH_ICRS`, `SWISSEPH_NO_ABERRATION`, `SWISSEPH_NO_DEFLECTION` | all `false` | Corrections; all `false` = apparent positions in the ecliptic of date. |
| `default_house_system` | `SWISSEPH_HOUSESYSTEM` | `P` (Placidus) | System used by `houses()` without an argument (its `HouseSystems` letter); an unknown letter throws `InvalidArgumentException`. |
| `on_ephemeris_fallback` | `SWISSEPH_ON_FALLBACK` | `log` | `log` or `throw` when the library falls back to a less precise ephemeris; any other value throws `InvalidArgumentException`. |
| `timeout` | `SWISSEPH_TIMEOUT` | `10` | Seconds per calculation; `0` = no limit. |

**Apparent positions are the default.** Light time, aberration, light deflection and nutation are applied,
which is what the library computes without flags. 0.x always computed true positions without nutation; to get
those numbers back set `SWISSEPH_TRUE_POSITIONS=true` and `SWISSEPH_NO_NUTATION=true` (the 0.x value `nonut` is
still understood), or pass the options per request:

```php
// @test
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\CalculationOptions;

$frame = Swisseph::positions()
    ->at('2026-03-20 12:00')
    ->options(new CalculationOptions(
        ephemeris: EphemerisKind::SWISS,
        truePositions: true,
        noNutation: true,
    ))
    ->get();
```

Every builder takes `options()`. The event searches (rise/set, transits, eclipses, occultations, heliacal events,
orbital elements) use only its `ephemeris`, as the library does.

## Conventions: dates, coordinates, units

**Dates are proleptic Gregorian**, like every Carbon/PHP date, also before the calendar reform of 15 October 1582,
before the year 1000 and BCE (astronomical numbering: `-0500` is 501 BC). Every instant in a result is a UTC
`Carbon`. A string given to a builder is read as UTC unless the builder takes a time zone (`at()` of positions
and of risings). A Carbon instance is an instant already: positions' `at($carbon, $timezone)` computes at that
instant whatever `$timezone` says (risings use the time zone to pick the local day). For a date recorded in the
Julian calendar, convert it first:

```php
// @test
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Support\Calendar;

$julianDate = Calendar::fromYmd(1500, 1, 1, julian: true);   // 1500-01-10 in the Gregorian calendar
$frame = Swisseph::positions()->at($julianDate)->get();

$jd = Calendar::julianDay($frame->at);    // Julian day (UT) of a Carbon instant
$at = Calendar::fromJulianDay($jd);       // and back
```

**Coordinates are (latitude, longitude[, elevation])** in every method, in degrees (north and east positive) and
metres above sea level. Since a swapped pair still type-checks, named arguments are the recommended call style.
Locations are validated (latitude ±90°, longitude ±180°, elevation −500…25 000 m); a value outside these ranges
throws `InvalidLocationException`.

**Units.** Angles in degrees, distances in AU, speeds per day, `deltaT` and `equationOfTime` in **seconds**,
`siderealTime` in **hours** [0, 24). All numbers have full double precision.

## Positions

```php
// @test
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Facades\Swisseph;

$frame = Swisseph::positions()
    ->at('2026-12-20 12:00', 'Europe/Warsaw')
    ->location(latitude: 52.2297, longitude: 21.0122, elevation: 100, place: 'Warsaw')
    ->houses(HouseSystems::PLACIDUS)
    ->get();

$sun = $frame->body(PlanetBody::SUN);
$sun->ecliptic->longitude;        // 268.5648… (degrees)
$sun->ecliptic->sign();           // ZodiacSign::SAGITTARIUS
$sun->ecliptic->degreeInSign();
$sun->ecliptic->isRetrograde();

$frame->houses->cusp(1);          // cusp of house 1
$frame->houses->angles->mc;
$frame->houses->used;             // the system actually computed (see below)
$frame->obliquity->true;
$frame->deltaT;                   // seconds
$frame->siderealTime;             // hours
```

Without `bodies()` the default set is computed: Sun to Pluto, the mean and true lunar node and the mean apogee
(Lilith). Without `at()` the instant is now. The result is an `AstroTimeFrame`:

| Property | Content |
|---|---|
| `at` | The instant (UTC `Carbon`). |
| `julianDayUt`, `julianDayEt`, `deltaT` | Julian days in UT and TT, and ΔT = TT − UT in seconds. |
| `location` | `GeoPosition` (latitude, longitude, elevation, place) or null. |
| `context` | `FrameContext`: observer, centre body, sidereal mode, ayanamsha, the library flags, and the ephemeris actually used. |
| `obliquity` | `Obliquity`: true and mean obliquity, nutation in longitude and in obliquity (of the date, whatever the observer or zodiac). |
| `siderealTime` | Local apparent sidereal time in hours; null without a location. |
| `equationOfTime` | Local apparent minus local mean time, in seconds. |
| `bodies` | `array<string, BodyPosition>` keyed by body key: `sun`, `moon`, `mean_node`, `star:Spica`, `asteroid:433`, `moon:9501`. |
| `houses` | `HouseCusps` (requested and used system, cusps 1–12 or 1–36 and their speeds, `Angles`) or null. |

`$frame->body(PlanetBody::SUN)` and `$frame->body('star:Spica')` look a body up by case or key.

### Bodies

```php
// @test
use DivineaLabs\Swisseph\Enums\Asteroid;
use DivineaLabs\Swisseph\Enums\FixedStar;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Facades\Swisseph;

$frame = Swisseph::positions()
    ->at('2026-12-20 12:00')
    ->bodies(PlanetBody::SUN, PlanetBody::MOON, PlanetBody::CHIRON)
    ->stars(FixedStar::SPICA, 'Algol')          // FixedStar case or any name in sefstars.txt
    ->asteroids(Asteroid::EROS)                  // Asteroid case or MPC number (needs its .se1 file)
    ->planetaryMoons(9501)                       // library number, 9501 = Io (needs the sat/ files)
    ->get();

array_keys($frame->bodies);   // ['sun', 'moon', 'chiron', 'star:Spica', 'star:Algol', 'asteroid:433', 'moon:9501']
```

The selectors add up in call order and drop duplicates. An empty star name or a number ≤ 0 throws
`InvalidPlanetBodySelectionException`; a star the catalogue does not know or a missing asteroid file throws
`CalculationFailedException` with the library's message.

### Sections

The ecliptic position (longitude, latitude, distance and their speeds) is always computed. Ask for more with
`with()`; a section you did not ask for is `null` on every `BodyPosition`.

| Section | `BodyPosition` property | Needs |
|---|---|---|
| `Section::EQUATORIAL` | `equatorial`: right ascension, declination, distance and speeds; `meridianDistance($armc)` | |
| `Section::HORIZONTAL` | `horizontal`: azimuth (from south, westward), true and apparent altitude; `zenithDistance()`, `isAboveHorizon()` | `location()` |
| `Section::CARTESIAN` | `cartesian`: x, y, z and speeds, ecliptic and equatorial | |
| `Section::HOUSE_POSITION` | `housePosition`: 1.0 ≤ x < 13.0 (< 37.0 for Gauquelin sectors); `null` for a body the house system cannot place | `location()`, `houses()`; geocentric or topocentric observer |
| `Section::PHENOMENA` | `phenomena`: phase angle, phase, elongation, apparent diameter, magnitude | not for fixed stars |
| `Section::NODES` | `nodes`: ascending and descending node, perihelion, aphelion (`EclipticCoordinates` each) | |
| `Section::GAUQUELIN` | `gauquelinSector`: 1.0 ≤ x < 37.0 | `location()`; geocentric or topocentric observer |

```php
// @test
use DivineaLabs\Swisseph\Enums\GauquelinMethod;
use DivineaLabs\Swisseph\Enums\NodesMethod;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Section;
use DivineaLabs\Swisseph\Facades\Swisseph;

$frame = Swisseph::positions()
    ->at('2026-12-20 21:00')
    ->location(latitude: 52.2297, longitude: 21.0122)
    ->bodies(PlanetBody::MOON, PlanetBody::MARS, PlanetBody::MEAN_NODE)
    ->with(Section::EQUATORIAL, Section::HORIZONTAL, Section::PHENOMENA, Section::NODES, Section::GAUQUELIN)
    ->atmosphere(pressureHpa: 1000, temperatureC: 5)    // refraction; default 1013.25 hPa, 15 °C
    ->nodesMethod(NodesMethod::OSCULATING)               // default MEAN
    ->gauquelinMethod(GauquelinMethod::WITH_LATITUDE)    // default
    ->get();

$moon = $frame->body(PlanetBody::MOON);
$moon->horizontal->apparentAltitude;
$moon->phenomena->phase;                        // illuminated fraction
$frame->body(PlanetBody::MARS)->nodes->ascending->longitude;
$frame->body(PlanetBody::MEAN_NODE)->nodes;     // null: the library has no nodes for it
```

Documented `null`s and rules:

- **Nodes** are `null` for bodies the library has no nodes and apsides of: the lunar nodes and apsides, the
  fictitious bodies, planetary moons and fixed stars. The default body set works with every section.
- **Gauquelin sector** is `null` for a circumpolar body (no rise or set) under the rise/set methods 2–5. The
  sector is measured from the horizon, so it does not depend on the zodiac or reference frame (sidereal, J2000,
  ICRS); it is rejected for a heliocentric, barycentric or planetocentric observer. Its refracted methods use the
  same atmosphere as `Section::HORIZONTAL`: `atmosphere()`, else 1013.25 hPa and 15 °C.
- **House position** is a place in the observer's sky too: it is computed from the tropical position of date
  (geocentric, or topocentric for a topocentric observer), so a sidereal, J2000 or ICRS frame gives the same value
  as the tropical one, and the body lies between the frame's own cusps of that house. It is rejected for a
  heliocentric, barycentric or planetocentric observer.
- **Phenomena** under a heliocentric or barycentric observer are geocentric (the library computes them from the
  Earth); phenomena and nodes are rejected for a planetocentric observer.
- **Relations** (`relativeTo()`) apply to the ecliptic and equatorial sections only.

### Houses

`houses(HouseSystems::KOCH)` adds `HouseCusps` (with no argument: `swisseph.default_house_system`). Some systems
cannot be computed inside the polar circles (Placidus, Koch and others): the library then computes Porphyry, and
`$frame->houses->used` says so (`fellBack()` is true). Every body is still computed.

### Observer and zodiac

```php
// @test
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Relation;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Facades\Swisseph;

// Sidereal (Lahiri), seen from the observer's place
$frame = Swisseph::positions()
    ->at('2026-12-20 12:00')
    ->location(latitude: 28.6139, longitude: 77.2090)
    ->observer(ObserverPosition::TOPOCENTRIC)
    ->sidereal(Sidereal::LAHIRI)
    ->get();
$frame->context->ayanamsha;

// Jupiter seen from Mars
Swisseph::positions()->observer(ObserverPosition::PLANETOCENTRIC, PlanetBody::MARS)
    ->bodies(PlanetBody::JUPITER)->get();

// A custom ayanamsha: 23.5° at JD 2451545.0 (UT)
Swisseph::positions()->siderealCustom(2451545.0, 23.5)->get();

// Every body as its difference to the Sun (or Relation::MIDPOINT)
Swisseph::positions()->relativeTo(PlanetBody::SUN, Relation::DIFFERENCE)->get();
```

Observers: `GEOCENTRIC` (default), `TOPOCENTRIC` (needs `location()`), `HELIOCENTRIC`, `BARYCENTRIC`,
`PLANETOCENTRIC` (needs the centre body). Fixed stars have no planetocentric position: under `PLANETOCENTRIC`
they stay geocentric (as in swetest), while planets, also a `relativeTo()` reference, are seen from the centre
body. `sidereal()` and `siderealCustom()` replace each other. With a custom
ayanamsha `context->sidereal` is `null` (no `Sidereal` case describes it); `context->ayanamsha` and the
`SEFLG_SIDEREAL` bit in `context->flags` are set.

### Series

```php
// @test
use Carbon\Carbon;
use Carbon\CarbonInterval;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Facades\Swisseph;

$series = Swisseph::positions()
    ->at('2026-01-01')
    ->bodies(PlanetBody::SUN, PlanetBody::MOON)
    ->series(365, CarbonInterval::day())   // or a number of days: series(365, 1.0); negative steps go back, zero is rejected
    ->getSeries();

count($series);                                    // 365
$series->first()->at;                              // 2026-01-01 00:00 UTC
$series->at(Carbon::parse('2026-07-01', 'UTC'));   // the frame at that instant, or null

foreach ($series as $frame) {
    $frame->body(PlanetBody::MOON)->ecliptic->longitude;
}

// Frames computed one at a time as you consume them (flat memory for long series)
foreach (Swisseph::positions()->at('2026-01-01')->series(24, CarbonInterval::hour())->cursor() as $frame) {
    $frame->at;
}
```

Steps have a fixed length: a `CarbonInterval` of days, hours, minutes or seconds, or a number of days.
**Month and year steps are not supported** (their length varies; they throw `InvalidArgumentException`).
`series()` with a count below 1 throws `InvalidStepCountException`. `getSeries()` without `series()` returns one
frame.

### Validation

Settings are checked when the computation starts, so their order does not matter. Without a location,
`HORIZONTAL`, `HOUSE_POSITION`, `GAUQUELIN`, `houses()` and a topocentric observer throw
`LocationNotSetException`; `HOUSE_POSITION` without `houses()` throws `InvalidArgumentException`. Invalid values
(`atmosphere()` with a negative pressure, a planetocentric observer without a centre) throw at the setter.

## House position of any point

The house an arbitrary ecliptic point falls in, e.g. a transiting planet's longitude against natal houses:

```php
// @test
use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Facades\Swisseph;

$position = Swisseph::housePosition(
    eclipticLongitude: 123.4,   // of date (sidereal when $sidereal is given)
    eclipticLatitude: 0.0,
    at: Carbon::parse('1990-05-17 08:30', 'UTC'),
    location: GeoPosition::validated(latitude: 52.2297, longitude: 21.0122),
    system: HouseSystems::PLACIDUS,
);

$position->value;        // 1.0 ≤ value < 13.0 (< 37.0 for Gauquelin sectors)
$position->used;         // PORPHYRY when the requested system fell back
```

A point the system cannot place (Koch for a point off the ecliptic it treats as circumpolar, Placidus near the
polar circles) throws `Native\HousePositionFailedException`. In a frame, such a body's `housePosition` is `null`
instead.

A sidereal point gets the ayanamsha of the date added back: its house is the house of the same tropical point,
as in a sidereal frame. `options: new CalculationOptions(...)` overrides the configured ephemeris and corrections
(J2000 and ICRS do not apply: the point is of date); an ephemeris fallback is reported as everywhere. A point
with a non-finite longitude or a latitude outside ±90° throws `InvalidArgumentException`.

## Crossings

When a body reaches a given longitude:

```php
// @test
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Facades\Swisseph;

// The March equinox: the Sun at 0°
$equinox = Swisseph::crossings()->sun()->longitude(0.0)->after('2026-01-01')->first();
$equinox->at;            // 2026-03-20 14:45:57 UTC

// The next three times the Moon reaches 123.4°
$moon = Swisseph::crossings()->moon()->longitude(123.4)->after('2026-01-01')->next(3);

// The Moon crossing the ecliptic (its node), with the Moon's longitude there
$node = Swisseph::crossings()->moonNode()->after('2026-01-01')->first();
$node->longitude;

// Heliocentric crossings can search backwards too
$mars = Swisseph::crossings()->heliocentric(PlanetBody::MARS)->longitude(0.0)->before('2026-01-01')->first();

// Sidereal longitude (Sun entering sidereal Aries)
Swisseph::crossings()->sun()->longitude(0.0)->sidereal(Sidereal::LAHIRI)->after('2026-01-01')->first();
```

Each result is a `CrossingData` (`at`, `julianDayUt`, and for the node crossing `longitude`/`latitude`).
`next($n)` repeats the search from each hit; backwards it returns the latest crossing first. `before()` is for
heliocentric crossings only. The Sun, the Moon, the lunar nodes and apsides cannot be searched
heliocentrically (`UnsupportedEventBodyException`). A missing kind or longitude throws
`CrossingTargetNotSetException`.

## Rise and set

```php
// @test
use DivineaLabs\Swisseph\Enums\DiscMode;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Facades\Swisseph;

// A UTC day
$sun = Swisseph::risings()
    ->at('2026-02-14')
    ->location(latitude: 51.107883, longitude: 17.038538)
    ->get();                                              // the Sun unless body() says otherwise

$sun->rise()?->utcAt;
$sun->set()?->utcAt;
$sun->dayLength();

// A local day (from local midnight to the next), with local times
$moon = Swisseph::risings()
    ->at('2026-02-14', 'Europe/Warsaw')
    ->location(latitude: 51.107883, longitude: 17.038538)
    ->body(PlanetBody::MOON)
    ->discMode(DiscMode::CENTER)
    ->atmosphere(pressureHpa: 1013.25, temperatureC: 15)   // the default
    ->get();

$moon->rise()?->localAt;

// Several bodies
$batch = Swisseph::risings()
    ->at('2026-02-14')
    ->location(latitude: 51.107883, longitude: 17.038538)
    ->getMany([PlanetBody::SUN, PlanetBody::MOON, PlanetBody::SATURN]);
$batch->forBody(PlanetBody::SATURN)?->rise();
```

The day is a UTC day (no time zone, or `'UTC'`): `localAt` and `localDate` are null. With a time zone it is the
local calendar day, from local midnight to the next (23 or 25 hours on a DST change), and events carry local
times too. The time of day you pass is ignored. A day can have a rise without a set, or neither (the Moon skips
one about once a month, the Sun in the polar night): `rise()` / `set()` return null. Pass `strict: true` to
throw `RiseSetNotFoundException` instead (`get(strict: true)`, `getMany($bodies, strict: true)`). Options: `body()`
(default the Sun), `discMode()` (`BOTTOM` default, `CENTER`, `HINDU`),
`withoutRefraction()`, `atmosphere()`, `options()`. A location is required (`LocationNotSetException`).

## Meridian transits

```php
// @test
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Facades\Swisseph;

$transits = Swisseph::meridianTransits()
    ->forBody(PlanetBody::VENUS)
    ->location(latitude: 51.107883, longitude: 17.038538)
    ->from('2026-01-01')
    ->count(2)
    ->get();

foreach ($transits->all() as $transit) {
    $transit->upperTransitAt;   // Carbon (UTC)
    $transit->lowerTransitAt;
    $transit->date;             // 'Y-m-d' (UTC) of the upper transit
}
```

`count($n)` always returns `$n` upper/lower pairs. `from()` defaults to now; a location is required.

## Eclipses

```php
// @test
use DivineaLabs\Swisseph\Facades\Swisseph;

// The next two solar eclipses anywhere on Earth
$eclipses = Swisseph::eclipses()->solar()->from('2026-01-01')->count(2)->get();

foreach ($eclipses->all() as $eclipse) {
    $eclipse->type;                     // EclipseType: TOTAL, ANNULAR, PARTIAL, HYBRID
    $eclipse->centrality;               // Centrality (global solar eclipses)
    $eclipse->maxAt;                    // Carbon (UTC)
    $eclipse->magnitudes->primary;
    $eclipse->saros->series;
    $eclipse->location?->latitude;      // place of maximum (global)
    $eclipse->contacts->partialStart;   // ?Carbon
}

// Total lunar eclipses
Swisseph::eclipses()->lunar()->onlyTotal()->from('2026-01-01')->count(2)->get();

// Solar eclipses seen from a place
Swisseph::eclipses()->solar()->local(latitude: 52.2297, longitude: 21.0122)->from('2026-01-01')->get();
```

Filters: `onlyTotal()`, `onlyPartial()`, `onlyAnnular()`, `onlyHybrid()`, `onlyPenumbral()`, `onlyCentral()`,
`onlyNonCentral()`; plus `from()` (default now), `count()` (≥ 1), `backward()`. Filter combinations the library
can never match throw `InvalidEclipseFilterException` before searching (use one type alone, or types with a
centrality). Lunar eclipses have no `local()` search. Without `solar()`/`lunar()` `get()` throws
`EclipseKindNotSetException`. Contacts are exact instants with their own date (null when the library has none).

## Occultations

```php
// @test
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Facades\Swisseph;

// Occultations of Jupiter by the Moon, anywhere on Earth
$events = Swisseph::occultations()->forBody(PlanetBody::JUPITER)->from('2026-01-01')->count(2)->get();

foreach ($events->all() as $event) {
    $event->type;                      // OccultationType: TOTAL, ANNULAR, PARTIAL, HYBRID (Sun)
    $event->maxAt;
    $event->contacts->exteriorStart;
}

// A star seen from a place; visibility tells whether daylight hides it
$local = Swisseph::occultations()
    ->forStar('Spica')
    ->local(latitude: 52.2297, longitude: 21.0122)
    ->from('2026-01-01')
    ->get();
$local->first()?->visibility;          // ?OccultationVisibility (null = at night)
```

Targets: planets (not the Moon, the Earth, the lunar nodes and apsides: `UnsupportedEventBodyException`) and
fixed stars. Without a target `get()` throws `OccultationTargetNotSetException`. A star the Moon never occults
throws `CalculationFailedException` with the library's message. A search stops after 20000 lunar cycles (about
1600 years, as swetest does): when fewer than `count()` occultations fall in that range, it returns the ones found,
without an exception, so check `count()` of the result for targets that are rarely occulted.

## Heliacal events

```php
// @test
use DivineaLabs\Swisseph\Enums\FixedStar;
use DivineaLabs\Swisseph\Enums\HeliacalEventType;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Facades\Swisseph;

$events = Swisseph::heliacal()
    ->forBody(PlanetBody::VENUS)
    ->location(latitude: 51.107883, longitude: 17.038538)
    ->from('2026-01-01')
    ->get();

foreach ($events->all() as $event) {
    $event->type;              // HeliacalEventType
    $event->at;                // Carbon (UTC)
    $event->optimumAt;
    $event->durationMinutes;
}

$risings = Swisseph::heliacal()
    ->forStar(FixedStar::SIRIUS)
    ->location(latitude: 30.0444, longitude: 31.2357)
    ->from('2026-01-01')
    ->atmosphere(pressureHpa: 1013.25, temperatureC: 25.0, humidityPercent: 40.0, visualRangeKm: 0.0)
    ->withObserver(age: 36.0, sn: 1.0)
    ->get()
    ->ofType(HeliacalEventType::HELIACAL_RISING);
```

Bodies: the Moon and Mercury to Neptune, or a fixed star. A location and a target are required
(`LocationNotSetException`, `HeliacalTargetNotSetException`). When the library finds no event (e.g. Neptune at
high latitudes: "no heliacal date found within 5 synodic periods") `CalculationFailedException` is thrown.

## Orbital elements

```php
// @test
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Facades\Swisseph;

$elements = Swisseph::orbitalElements()->forBody(PlanetBody::MARS)->from('2026-01-01 00:00')->get();

$elements->semiAxis;              // AU
$elements->eccentricity;
$elements->inclination;           // degrees, mean ecliptic J2000
$elements->timePericenterAt;      // Carbon (UTC)
$elements->siderealPeriodYears;
```

`from()` is an instant in UT (default now). The Sun, the lunar nodes and apsides have no orbital elements
(`UnsupportedEventBodyException`).

## Errors, timeout and ephemeris fallback

| Exception | When |
|---|---|
| `CalculationFailedException` | The library could not compute the request (unknown star, missing asteroid file, no event found…). The message is the library's. |
| `CalculationTimedOutException` | The calculation ran longer than `swisseph.timeout` seconds. |
| `EphemerisFallbackException` | The library used a less precise ephemeris and `on_ephemeris_fallback` is `throw`. |
| `FfiUnavailableException` | `ext-ffi` is missing or disabled, or the library cannot be loaded. |
| `InvalidArgumentException` subclasses | Invalid requests: `InvalidLocationException`, `LocationNotSetException`, `InvalidStepCountException`, `UnsupportedEventBodyException`, `InvalidEclipseFilterException`, … |

```php
// @test
use DivineaLabs\Swisseph\Exceptions\CalculationFailedException;
use DivineaLabs\Swisseph\Facades\Swisseph;

try {
    Swisseph::positions()->stars('NoSuchStar')->get();
} catch (CalculationFailedException $e) {
    $e->getMessage();   // the library's message: "… could not find star name nosuchstar"
}
```

**Timeout.** A single library call cannot be interrupted, so the deadline is checked between calls (each frame
of a series, each step of an event search). A calculation can overrun by the length of one call; an eclipse or
occultation search for a rare configuration can take a few seconds in one call. Keep `count()` of event
searches modest in web requests. Only calculation time counts: the time your code spends between two frames of
`cursor()` (writing each frame to a database, say) does not.

**Ephemeris fallback.** When a `.se1` file for the requested date is missing, the library silently computes with
the less precise Moshier ephemeris (and a missing JPL file falls back to the Swiss files). The package detects
it: `log` (default) writes one warning per distinct message per process, `throw` raises
`EphemerisFallbackException`. `$frame->context->ephemeris` tells which ephemeris was actually used. In a
`cursor()` series the fallback is reported at the first frame that has it, before that frame is handed out.

## Serialisation

The positions results (`AstroTimeFrame`, `AstroTimeSeries` and their parts), `CrossingData` and `HousePosition`
are plain readonly classes whose `toArray()` uses snake_case keys. The event results (eclipses, occultations,
rise/set, transits, heliacal events, orbital elements) are `spatie/laravel-data` objects as in 0.x, with their
property names (camelCase) as keys. The frame of the first positions example, with the Sun only (`…` marks
shortened lists):

```json
{
  "at": "2026-12-20T11:00:00.000000+00:00",
  "julian_day_ut": 2461394.9583333335,
  "julian_day_et": 2461394.959133506,
  "delta_t": 69.13490732648526,
  "location": {"latitude": 52.2297, "longitude": 21.0122, "elevation": 100, "place": "Warsaw"},
  "context": {"observer": "geo", "center": null, "sidereal": null, "ayanamsha": null, "flags": 258, "ephemeris": "swiss"},
  "obliquity": {"true": 23.437663293195826, "mean": 23.435770893914626, "nutation_longitude": 0.0026622956155341383, "nutation_obliquity": 0.0018923992811998881},
  "sidereal_time": 18.337384093787577,
  "equation_of_time": 147.05333923935086,
  "bodies": {
    "sun": {
      "body": {"kind": "planet", "id": 0, "name": "SUN", "key": "sun"},
      "ecliptic": {"longitude": 268.5648339491772, "latitude": 0.0002221123241936557, "distance": 0.9838366498478572,
                   "longitude_speed": 1.0178548359306465, "latitude_speed": 2.52188725809511e-5, "distance_speed": -7.893711557177203e-5},
      "equatorial": null, "horizontal": null, "cartesian": null, "house_position": null,
      "phenomena": null, "nodes": null, "gauquelin_sector": null
    }
  },
  "houses": {
    "requested": "P", "used": "P",
    "cusps": {"1": 12.418655756251036, "2": 55.021033118583595, "…": "…", "12": 319.03490285075105},
    "cusp_speeds": {"1": 871.4265701669032, "…": "…"},
    "angles": {"ascendant": 12.418655756251036, "mc": 274.64512375673206, "armc": 275.0607614068137, "vertex": 184.12844765233442,
               "equatorial_ascendant": 5.513166866561082, "co_ascendant_koch": 3.5367213315641948,
               "co_ascendant_munkasey": 8.285850381353393, "polar_ascendant": 183.53672133156422,
               "speeds": [871.4265701669032, 331.6101678100143, "…"]}
  }
}
```

Instants are ISO 8601 strings with microseconds, enums their backing values (`context.sidereal` and
`context.center` the case names). The keys of every class are listed in [docs/dto.md](docs/dto.md).

## Testing

```bash
composer test
```

The suite needs the built library and ephemeris files (`native/build.sh --with-swetest` into `build/native`, the files in
`build/ephe`; override with `SWISSEPH_TEST_LIBRARY`, `SWISSEPH_TEST_EPHE`, `SWISSEPH_TEST_SWETEST`). Results are
compared with the `swetest` program built from the same release, within the precision it prints.

In your application's tests, calculations are fast enough to run for real (a chart takes a fraction of a
millisecond), and that is the better test: it needs the library and ephemeris files on the test machine
(`php artisan swisseph:install --with-library`).

To stub the calculation instead, mock the facade. The builders are fluent, so stub the whole chain the code
under test calls, with Mockery's `->` chain syntax (the arguments are not matched), and return a real result: the
frames and event Data are `final` or `readonly`, so they cannot be mocked, but you can build one once, or keep
one serialised as a fixture.

```php
// @test
use DivineaLabs\Swisseph\Facades\Swisseph;

$frame = Swisseph::positions()->at(now())->get();   // compute before the facade is mocked

Swisseph::shouldReceive('positions->at->houses->get')->once()->andReturn($frame);

// the code under test, which does exactly this:
$same = Swisseph::positions()->at(now())->houses()->get();
```

A call the chain does not list (another method, another order) is not stubbed and fails the test. The facade is
reset between Laravel tests. To replace the whole service, bind your own class:
`app()->bind(\DivineaLabs\Swisseph\Swisseph::class, fn () => new MyFakeSwisseph)` followed by
`Swisseph::clearResolvedInstance('swisseph')`. Do not fake `Native\Library`: it is the process's library handle,
not a seam for results.

## Documentation

- [Upgrading from 0.x](UPGRADE.md)
- [Data objects](docs/dto.md)
- [Enums](docs/enums.md)
- [Environment variables](docs/env.md)

## Changelog

Please see [CHANGELOG](CHANGELOG.md) for more information on what has changed recently.

## Contributing

Please see [CONTRIBUTING](CONTRIBUTING.md) for details.

## Security Vulnerabilities

Please review [our security policy](../../security/policy) on how to report security vulnerabilities.

## About Divinea Labs

This package is developed by **Divinea Labs**.

Divinea builds applications and technologies that support human development,
with a strong emphasis on personal freedom, privacy, and conscious interaction
with natural cycles.

Laravel Swisseph is part of a broader ecosystem of tools designed to remain
local, transparent, and under the user's control.

## Credits

- **Divinea Labs** – project vision, architecture and long-term maintenance
- skyel – original author and core implementation
- [All Contributors](../../contributors)

## License

The MIT License (MIT). Please see [License File](LICENSE.md) for more information.
