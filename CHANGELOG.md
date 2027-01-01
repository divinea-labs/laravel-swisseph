# Changelog

All notable changes to `laravel-swisseph` will be documented in this file.

## v1.1.0 — Proserpina - 2027-01-01

### Added

- **`PlanetBody::PROSERPINA`** (57, slug `proserpina`): the hypothetical planet of Swiss Ephemeris' `seorbel.txt`,
  the one fictitious body of that range the enum left out.

## v1.0.2 — A house position computed with a warning is kept - 2026-12-20

### Fixed

- **A house position Swiss Ephemeris computes with a warning is kept.** `swe_house_pos` sets its message alongside
  a valid position for Pullen SD (`L`) and Pullen SR (`Q`) ("using simplified algorithm"), for Koch in the
  circumpolar area ("doubtful result") and for Gauquelin there ("Otto Ludwig procedure"). 1.0.0 and 1.0.1 treated
  every message as a failure, so with `Section::HOUSE_POSITION` every body of a Pullen chart had a `null`
  `housePosition`, and `Swisseph::housePosition()` threw. Only a returned 0 is a failure now.

## v1.0.1 — A body a house system cannot place no longer fails the frame - 2026-12-20

### Fixed

- **One body a house system cannot place no longer fails the frame.** With `Section::HOUSE_POSITION`, Koch cannot
  place a body off the ecliptic it treats as circumpolar (the mean apogee, about 5° of latitude, fails at
  mid latitudes) and Placidus fails near the polar circles; 1.0.0 then threw `CalculationFailedException` for the
  whole frame or series. That body's `housePosition` is now `null` and the rest of the frame is computed.
  `Swisseph::housePosition()` for one point still throws, now as `Native\HousePositionFailedException` (a
  `CalculationFailedException`, as before).

## v1.0.0 — Native Swiss Ephemeris core over PHP FFI - 2026-12-20

1.0 is a rewrite. The package calls the Swiss Ephemeris C library in-process through PHP FFI and builds typed Data
straight from it. The `swetest` program, the command builders and the text parsers are gone from the runtime;
`swetest` is kept only as the reference the test suite compares results with. Every removed or renamed API is
listed in [UPGRADE.md](UPGRADE.md).

### Breaking

- **`ext-ffi` and `libswe.so` (Swiss Ephemeris v2.10.04) are required.** No `swetest` executable is used;
  `swisseph.executable` and `swisseph.eph_options` are removed.
- **Coordinates are `(latitude, longitude[, elevation])`** in every method (`location()`, `local()`), validated
  against the library's ranges (`InvalidLocationException`). 0.x took longitude first.
- **Apparent positions by default** (light time, aberration, deflection and nutation applied). 0.x always used
  true positions without nutation; `SWISSEPH_TRUE_POSITIONS=true` and `SWISSEPH_NO_NUTATION=true` restore that.
  The ephemeris is chosen with `SWISSEPH_EPHEMERIS=swiss|jpl|moshier` (was `SWISSEPH_EPHEMERIS_TYPE=eswe…`), and
  per request with `options(new CalculationOptions(...))`, which replaces `EphOptions` / `withEphOptions()`.
- **New positions API and frame.** `PositionsBuilder` takes `at()`, `location()`, `bodies()`, `stars()`,
  `asteroids()`, `planetaryMoons()`, `observer()`, `sidereal()`, `siderealCustom()`, `with(Section…)`,
  `houses()`, `relativeTo()`, `series()`, `cursor()`. `AstroTimeFrame` holds typed `BodyPosition`s (ecliptic,
  equatorial, horizontal, cartesian, house position, phenomena, nodes and apsides, Gauquelin sector), `HouseCusps`
  with the system actually used, and frame values (ΔT, obliquity and nutation, sidereal time, equation of time,
  ayanamsha, the ephemeris used). Its `toArray()` has a new snake_case shape. `PlanetBodyData`,
  `PlanetBodyPropertyData`, `HouseData`, `HousePropertyData`, `AstroProperties`, `ComputedValue` and
  `PlanetBodySelection` are removed.
- **Series steps have a fixed length** (a `CarbonInterval` of days/hours/minutes/seconds or a number of days);
  month and year steps are not supported, and a series of more than one frame rejects a step shorter than a
  microsecond, zero included (`InvalidArgumentException`).
- **Event builders:** `at()` / `setLocation()` → `location()` with latitude first; `count()` below 1 throws
  `InvalidStepCountException` (0 used to mean 20); `from()` defaults to now; risings and transits need a
  location (`LocationNotSetException` replaces `MeridianGeoPositionNotSetException` and
  `HeliacalGeoPositionNotSetException`); options swetest ignored (`searchBackward()`, `setStepDays()`,
  observer/optical models for rise/set, meridian `backward()`) are removed; `build()`, `getCliCommand()` and the
  executor/parser constructor seams are removed.
- **One builder vocabulary:** `RisingsBuilder` `setDateTime()` → `at()`, `setDiscMode()` → `discMode()`,
  `setRiseBody()` → `body()`, `getRiseSetEvents()` / `getSunEvents()` → `get()`, `getRiseSetEventsForBodies()` →
  `getMany()`; `HeliacalBuilder::withAtmosphere()` → `atmosphere(pressureHpa:, temperatureC:, humidityPercent:,
  visualRangeKm:)`.
- **Configuration is validated:** an unknown `SWISSEPH_HOUSESYSTEM` or `SWISSEPH_ON_FALLBACK` throws
  `InvalidArgumentException` (0.x silently used Placidus / `log`).
- **Library errors throw** `CalculationFailedException` with the library's message (unknown star, missing file,
  "no heliacal date found…", "occultation never occurs…") instead of returning meaningless rows or empty
  collections. A timeout throws `CalculationTimedOutException` instead of Symfony's `ProcessTimedOutException`.
- **Orbital elements** are computed for a UT instant (0.x: the day at 00:00 TT); `timePericenterCivil` (string)
  is replaced by `timePericenterAt` (`Carbon`). Bodies without elements are rejected.
- **Heliacal events** accept the Moon and Mercury to Neptune only; a target is required
  (`HeliacalTargetNotSetException`); a library error part-way through a multi-event search throws.
- **A config file published by 0.x breaks at boot** (it imports the removed `EphOptions`): delete it and republish
  before `composer update`; see UPGRADE.md, "Config and environment".
- **Occultations:** a search ends after 20 000 lunar cycles without enough events and returns what it found;
  `duration` stays null when the local circumstances at the place of maximum fall more than two days from the
  global maximum. `RisingsBuilder` and `MeridianTransitBuilder` are no longer `final`.
- **Dates are proleptic Gregorian** before 1582 too (0.x let swetest read them as Julian calendar dates). Use
  `Support\Calendar::fromYmd($y, $m, $d, julian: true)` for a Julian calendar date.

### Added

- **Crossings:** `Swisseph::crossings()` for the Sun, the Moon, the Moon's node and heliocentric planets, in
  tropical or sidereal longitude, forwards (`after()`, `next($n)`) and, heliocentric, backwards (`before()`).
- **House position of any point:** `Swisseph::housePosition($eclipticLongitude, $eclipticLatitude, $at, $location, $system)`.
- **Sections:** equatorial, horizontal (with `atmosphere()`, validated: pressure >= 0 hPa, 0 = estimated from the
  elevation; temperature >= -273.15 °C), cartesian, phenomena, nodes and apsides
  (`nodesMethod()`), Gauquelin sectors (`gauquelinMethod()`).
- **Frame values:** ΔT (seconds), true and mean obliquity and nutation, local sidereal time (hours), equation of
  time (seconds), ayanamsha, and the ephemeris actually used.
- **`php artisan swisseph:install`:** downloads the ephemeris files (GitHub `aloistr/swisseph` at `v2.10.04`,
  verified against a bundled manifest of sizes and git blob SHA-1s; numbered asteroids from `ephe.scryr.io`, the
  archive linked from astro.com; JPL DE440/DE441 from NASA JPL), optionally builds the library
  (`--with-library`), and runs `swisseph:check`. Run without selection options on a terminal (stdin a TTY) it asks for the
  years, the extras (asteroids, planetary moons, a JPL file, with their sizes) and, when no library is usable,
  whether to build `libswe.so`. After a build it writes `SWISSEPH_LIBRARY` into the app's `.env` (on confirmation,
  also after `--with-library` on a terminal; with `--no-interaction` or without a TTY only with `--write-env`),
  replacing an existing line and leaving the rest of the file untouched, and the final check already uses the new
  library. Without a TTY (CI, Composer scripts) it asks nothing, as with `--no-interaction`. A missing or
  unwritable `.env` is not created or touched: the command prints the line to set instead.
- **JPL ephemeris file:** `swisseph.jpl_file` / `SWISSEPH_JPL_FILE` (default `de441.eph`).
- **Ephemeris fallback detection:** a silent switch to a less precise ephemeris is logged once per message
  (`SWISSEPH_ON_FALLBACK=log`) or thrown (`throw`, `EphemerisFallbackException`). Rise/set and meridian-transit
  searches check every event they find, so a search that runs past the end of the files reports it. A missing
  Moon file (`semo_*.se1`) next to the planet file counts too: the library then takes the Moon, and the Earth
  every geocentric position uses, from Moshier while still returning Swiss flags; the frame reports `MOSHIER`.
- **`php artisan swisseph:check`:** FFI mode, library location and version (warns when it is not 2.10.04),
  ephemeris and JPL files.
- `native/build.sh` builds `libswe.so` at the pinned release (it fetches exactly the tag, so git prints no
  "is not a commit" warning, and fails when tag v2.10.04 is not commit `06678c7`, e.g. moved upstream). It no
  longer builds `swetest`, which the package never runs: `--with-swetest` adds it for the package's own test suite. `native/preload.php` (`opcache.preload`) makes the
  default `ffi.enable=preload` work outside the CLI (PHP-FPM, `php -S`): it preloads the package's FFI
  classes, which that mode requires, and the library named by `SWISSEPH_LIBRARY` in the PHP master's environment,
  else `/usr/local/lib/libswe.so` when that file exists. The library is optional there: without it the preloaded
  classes load `swisseph.library` per request. With a root PHP-FPM master and `opcache.preload_user`, where PHP
  forbids `FFI::load()`, it skips the library instead of stopping PHP-FPM from starting (`ffi.preload` can preload
  the library there); any other failure to preload, ext-ffi missing in that SAPI included, is a startup warning. `ffi.enable=1` needs no preloading. `tests/fpm/run.sh` checks these setups on a real
  PHP-FPM with nginx in CI.
- New enums: `Section`, `Relation`, `NodesMethod`, `GauquelinMethod`, `EphemerisKind`, `BodyKind`, `ZodiacSign`,
  `ObserverPosition::GEOCENTRIC`, `Centrality`, `OccultationVisibility`, `OccultationType::HYBRID`.

### Changed

- Every value has full double precision, and every instant is a UTC `Carbon` to the microsecond (0.x read
  swetest's printed decimals: 0.1 s for event times).
- A chart (10 planets and Placidus houses) takes about 0.09 ms and a 365-day series of 13 bodies about 25 ms,
  with no process per request.
- The services set all library state (ephemeris path, JPL file, sidereal mode, observer) at the start of every
  calculation, so long-running workers (Octane, Horizon) never leak state between requests.
- `phpdocumentor/reflection` is no longer required; the unused skeleton factories and migration stub are gone, and
  the benchmarks are left out of the dist archive. `swisseph:install` works without ext-curl (Guzzle's stream
  handler, with a read timeout as the stall guard).

### Fixed (compared with 0.3.6)

- Events before 1582, before the year 1000 and BCE are returned, with Gregorian dates.
- Hybrid and non-central solar eclipses, hybrid occultations of the Sun, local occultations by daylight
  (`visibility`), eclipses whose maximum swetest printed with space-padded times, and series frames at exactly
  00:00 UT are returned. Global solar eclipse filters that can never match throw `InvalidEclipseFilterException`
  at once.
- Event searches compute the requested body: 0.x sent swetest body numbers, so Chiron, the nodes and every body
  numbered 10 or higher were computed as another body. Bodies an event cannot be computed for throw
  `UnsupportedEventBodyException`.
- A day with only a rise or only a set returns that event; `count($n)` meridian transits always returns `$n`.
- Eclipse and occultation contacts carry their own date (0.x used the date of the maximum).
- A house system the library cannot compute at a polar latitude is reported as `HouseCusps::$used` (Porphyry),
  not as a body row.
- House positions in sidereal, J2000 and ICRS frames come from the tropical position of date, as the library
  requires: 0.x (swetest `-sid`) placed sidereal longitudes against a tropical ARMC, about one ayanamsha off.
  House positions are rejected for heliocentric, barycentric and planetocentric observers.

## v0.3.6 — Planet descriptions are text again - 2026-09-17

`PlanetBody::getAdditionalInformation()` wrapped five descriptions (Harrington, Nibiru, Vulcan, Selena, Waldemath) in backticks. In PHP a backtick is not a string delimiter but the shell-execution operator, the same as `shell_exec()`. Calling the method didn't return the description: it tried to run the prose as a shell command (`This is another attempt to predict…`) and returned that command's output, which is `null`. So no description ever reached a caller. PHP 8.5 also warns about the operator, which is where the deprecation notice in consuming test suites came from.

### What's changed

**`PlanetBody::getAdditionalInformation()` returns the text.** Harrington, Nibiru, Vulcan and Waldemath now return their descriptions as ordinary single-line strings. The wording is unchanged; only the whitespace left by the source indentation is collapsed.

```php
PlanetBody::HARRINGTON->getAdditionalInformation();
// "This is another attempt to predict Planet X's orbit and position from perturbations…"

Selena returns null. Its entry was a verbatim copy of Vulcan's description, so it described the wrong body. No description is better than a wrong one. In practice nothing changes here, since the method already returned null for it.

The backtick operator is banned from src/. A new arch test scans the package's PHP tokens and fails if the operator appears anywhere in the source.

```
## v0.3.5 — House identity - 2026-09-11

### Why

Swiss Ephemeris writes the twelve house cusps and eight special points in one column, numbered 1–20, and `House` is backed by that raw number. So `13` is the Ascendant, not a thirteenth house, and nothing in the enum said so. Every consumer had to guess what a row was. At least one guessed wrong: it expected cusp rows named `'1'`…`'12'`, while the parser names them `'House 1'`…`'House 12'`. It read an empty cusp list for every chart, silently, and its tests stayed green because they were fed rows built on the same wrong assumption.

### What's new

**`House::cuspNumber(): ?int`** — the house number of the twelve cusps; `null` for the eight points:

```php
House::HOUSE_7->cuspNumber();    // 7
House::ASCENDANT->cuspNumber();  // null


```
**`House::slug(): string`** — a wire-safe identifier for all 20 cases. Cusps are `house_1`…`house_12`. The points are `ascendant`, `midheaven`, `armc`, `vertex`, `equatorial_ascendant`, `co_ascendant_koch`, `co_ascendant_munkasey` and `polar_ascendant`. Every slug matches `^[a-z][a-z0-9_]*$` and is unique across the enum.

**`House::fromName(string $name): ?self`** — the inverse of `getName()`. Returns `null` for a name that belongs to no house or point. `fromName('1')` is `null`, because the parser never produces that name.

**`HouseData::house(): House`** — the enum case behind a parsed row, which is how you reach the three methods above from a frame:

```php
foreach ($frame->houses as $row) {
    $cusp = $row['house']->house()->cuspNumber(); // 1..12, or null for a point
}


```
### Fixed

Three display names carried a stray double quote: `CO-Ascendant" (W. Koch)`, `CO-Ascendant" (M. Munkasey)`, `Polar Ascendant" (M. Munkasey)`. They now read `CO-Ascendant (W. Koch)`, `CO-Ascendant (M. Munkasey)` and `Polar Ascendant (M. Munkasey)`. If you compare against the old strings, update them, or better, compare enum cases or slugs.

## v0.3.4 — PlanetBody slugs - 2026-09-08

Additive release. Drop-in upgrade — `^0.3.0` already covers it, so no constraint needs to move.

### Why

`PlanetBody` is backed by the raw Swiss Ephemeris integer, and `getName()` returns a label written for people: `Mean Apogee (Lilith)`, `Neptune (Leverrier)`, `Selena / White Moon`. There was no stable string identifier in between, so every consumer serializing a body to JSON had to invent one. At least one of them didn't, and published `"Mean Apogee (Lilith)"` as a JSON object key — a key with a space and parentheses in it, which no TypeScript consumer can express without quoting the whole thing.

### What's new

**`PlanetBody::slug(): string`** — a wire-safe identifier for all 43 cases:

```php
PlanetBody::SUN->slug();        // 'sun'
PlanetBody::MEAN_APOG->slug();  // 'mean_apogee'
PlanetBody::TRUE_NODE->slug();  // 'true_node'

Every slug matches ^[a-z][a-z0-9_]*$ and is unique across the enum. Case-name abbreviations are expanded rather than carried over — MEAN_APOG becomes mean_apogee and INTP_PERG becomes interpolated_perigee — because a slug is a permanent public contract and an abbreviation in one is a wart you cannot remove later.

PlanetBody::fromName(string $name): ?self — the inverse of getName(), for callers that hold a label and need the case back. Returns null for a name belonging to no body, so an unknown label is something you can detect rather than something that silently becomes a wrong body.



```
## Restore phpdocumentor/reflection 6.x compatibility - 2026-09-06

Dependency fix. phpdocumentor/reflection was tightened to ^7.0 in #6, which blocked apps on the 6.x line from installing v0.3.1 and v0.3.2 — including the rise/set parser fix — with composer silently declining the upgrade rather than reporting the conflict. The constraint is ^6.1 || ^7.0 again, preserving the PHP 8.4 floor. No API change.

## v0.3.2 - Rise/set single-digit day fix - 2026-09-06

Bugfix release. RiseParser silently discarded rise/set lines for days 1–9 of every month, because swetest space-pads the day-of-month (6.09.2026) while the parser's guard required two digits. Strict-mode callers saw RiseSetNotFoundException on roughly a third of all dates. No API change; upgrading is a drop-in.

## v0.3.1 — FixedStar & Asteroid convenience enums - 2026-06-14

Description:
Two new enums make working with fixed stars and asteroids easier — readable,
auto-completable constants instead of "magic" strings and catalog numbers.
Fully additive and backward-compatible release.

### Added

- **`FixedStar` enum** (string-backed, 44 curated stars) — e.g.
  `FixedStar::SIRIUS`, `FixedStar::VEGA`, `FixedStar::ARCTURUS`. Values map to the
  Swiss Ephemeris catalog names (e.g. `RIGIL_KENTAURUS => 'Bungula'`).
- **`Asteroid` enum** (int-backed, 24 named asteroids) — e.g.
  `Asteroid::EROS` (433), `Asteroid::PSYCHE` (16), `Asteroid::LILITH` (1181).
- Selectors now accept the enum **alongside** the existing raw string/int:
  - `PositionsBuilder::selectFixedStar()` and `selectAsteroid()`
  - `OccultationsBuilder` and `HeliacalBuilder` (`forStar`)
  

### Changed

- `selectAsteroid(433)` can now be written as `selectAsteroid(Asteroid::EROS)`.
- `selectFixedStar('Sirius')` can now be written as `selectFixedStar(FixedStar::SIRIUS)`.
- Raw strings/ints still work — for stars/asteroids outside the curated list
  (the "long tail"), pass the value directly, just as before.

### Docs

- New `docs/enums.md` chapter covering both enums and raw input.
- README updated.

## [Unreleased] / 0.3.0

**BREAKING:** Entry points restructured into sub-builders — use `Swisseph::positions()` / `Swisseph::risings()` instead of the flat fluent API.

Migration:

```php
// Before (0.2.x)
Swisseph::setLocation(...)->setDateTime(...)->get();
Swisseph::setDateTime(...)->setLocation(...)->getSunEvents();

// After (0.3.0)
Swisseph::positions()->setLocation(...)->setDateTime(...)->get();
Swisseph::risings()->setDateTime(...)->setLocation(...)->getSunEvents();






```
Internal changes:

- Shared `ResolvesSwissephEnvironment` trait (executable/ephe-dir/date/time/eph-options).
- `SwissephCommandBuilder` renamed to `PositionsBuilder` (`src/Support/Positions/`).
- `SwissephParser` renamed to `PositionsParser` (`src/Support/Positions/`).
- `RiseCommandBuilder` renamed to `RisingsBuilder` (`src/Support/Rising/`).
- `SwissephExecutor` gains `runRaw()` + header-skip filtering for event mode output.
- `Swisseph` class is now a thin factory; terminal methods (`get()`, `getCliCommand()`, `getRiseSetEvents()`, etc.) live on the respective builder.

## v0.2.1 — Laravel 13 support - 2026-05-31

Adds official support for **Laravel 13**, alongside the existing Laravel 11 and 12.

This is a fully backward-compatible, additive release — no API changes, no removals.

### Added

- Laravel 13.x support (`illuminate/contracts` now allows `^13.0`)
- Laravel 13 to the GitHub Actions test matrix (Orchestra Testbench `^11.0`)

### Changed

- Widened `orchestra/testbench` dev requirement to `^9.0 || ^10.0 || ^11.0`

### Fixed

- Static analysis: configured Larastan `configDirectories` so `env()` calls in `config/swisseph.php` are no longer falsely flagged when
  analysing the package in isolation

**Compatibility:** PHP 8.3 / 8.4 · Laravel 11.x, 12.x, 13.x

## v0.2.0 — Rise/Set events pipeline - 2026-02-15

Adds a full rise/set calculation pipeline based on Swiss Ephemeris -rise.

Highlights:

- sunrise/sunset support
- any celestial body
- multi-body batch orchestration
- UTC + timezone filtering modes
- structured DTO output
- microsecond precision

Fully backward compatible with existing API.

## v0.2.0 - 2026-02-15

Added full rise/set events pipeline.

- sunrise / sunset support
- any celestial body
- batch orchestration
- Mode A (UTC day)
- Mode B (local calendar day)
- structured DTO output
- microsecond precision timestamps

Fully backward compatible.

## v0.1.2 - 2025-12-26

Improved developer experience by adding facade method annotations.

- Better IDE autocompletion
- Improved static analysis
- No runtime behavior changes

## v0.1.1 - 2025-12-24

v0.1.1 — Dependency Resolution Fix (PHP 8.4)

Enforced phpdocumentor/reflection >= 6.1 to prevent installation issues on PHP 8.4
Improved dependency resolution stability in projects with existing composer.lock

## v0.1.0 - 2025-12-23

Initial public release.

- Laravel 11.x and 12.x support
- PHP 8.3 and 8.4 compatibility
- Deterministic Swiss Ephemeris (swetest) CLI wrapper
- Explicit configuration and stable DTO output
