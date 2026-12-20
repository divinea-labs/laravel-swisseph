# Upgrading

## From 0.x to 1.0

1.0 computes everything in-process through the Swiss Ephemeris C library (PHP FFI) and returns typed Data
straight from it. The `swetest` program is no longer used at runtime, and with it go the command builders, the
text parsers and every API that spoke in `swetest` letters. This guide lists every removed or renamed class,
method, enum, config key and environment value. "0.x" means the last release, 0.3.6; items that only existed on
the unreleased FFI-engine branch are marked *(unreleased)*.

The five changes that touch every application:

1. **`ext-ffi` and `libswe.so` are required** (see [Requirements and setup](#requirements-and-setup)).
2. **Coordinates are `(latitude, longitude[, elevation])`** everywhere. 0.x took longitude first. Use named
   arguments (`latitude:`, `longitude:`): a swapped pair still type-checks, though values out of range now throw.
3. **Positions are apparent by default.** 0.x always computed true positions without nutation. Longitudes move by
   up to about 20″ (aberration) and 17″ (nutation). See [Calculation options](#calculation-options) to get the
   0.x numbers back.
4. **`PositionsBuilder` and `AstroTimeFrame` are new** (see [Positions](#positions)). The 0.x JSON shape of a
   frame is gone.
5. **Library errors and timeouts throw** `CalculationFailedException` / `CalculationTimedOutException` (see
   [Exceptions](#exceptions)).

### Requirements and setup

- `ext-ffi` is a hard requirement (`composer.json` `require`), and `libswe.so` built from Swiss Ephemeris
  **v2.10.04**. Build it with `php artisan swisseph:install --with-library` or `native/build.sh`.
- The `swetest` executable is not needed. `SWISSEPH_EXECUTABLE` and the `swisseph.executable` key are gone.
- Every SAPI but the CLI (PHP-FPM, `php artisan serve`) needs `opcache.preload` of
  `vendor/divinea-labs/laravel-swisseph/native/preload.php` under the default `ffi.enable=preload`, or
  `ffi.enable=1`; otherwise the first calculation throws `FfiUnavailableException`. Restart PHP after updating the
  package when it is preloaded. With a root PHP-FPM master and `opcache.preload_user`, PHP does not let
  `native/preload.php` preload the library itself, so set `SWISSEPH_LIBRARY` in `.env` (or use `ffi.preload`). The
  CLI, queue workers and Octane with Swoole or RoadRunner work as they are. See the README, "Runtime setup".
- Linux only (macOS for single-threaded runtimes).
- `php artisan swisseph:install` downloads the ephemeris files; `php artisan swisseph:check` reports the setup. Its
  output has no engine or swetest lines any more.
- `symfony/process` is no longer a runtime dependency of the package.

### Config and environment

| 0.x | 1.0 |
|---|---|
| `swisseph.executable` / `SWISSEPH_EXECUTABLE` | Removed (no swetest). Set `swisseph.library` / `SWISSEPH_LIBRARY` to `libswe.so` (or preload it). |
| `swisseph.eph_options` | Removed. Use `swisseph.ephemeris` and `swisseph.calculation.*`. |
| `SWISSEPH_EPHEMERIS_TYPE=eswe` / `ejpl` / `emos` | `SWISSEPH_EPHEMERIS=swiss` / `jpl` / `moshier` (default `swiss`). The old variable is ignored. |
| `SWISSEPH_TRUE_POSITIONS=true` | Still read, now a boolean: `true` = true positions. **Unset now means apparent positions** (0.x always added `-true`). |
| `SWISSEPH_NO_NUTATION=nonut` | Still read: `nonut` or any boolean true = no nutation. **Unset now means nutation applied** (0.x always added `-nonut`). |
| *(none)* | New booleans: `SWISSEPH_J2000`, `SWISSEPH_ICRS`, `SWISSEPH_NO_ABERRATION`, `SWISSEPH_NO_DEFLECTION`. |
| *(none)* | New `swisseph.jpl_file` / `SWISSEPH_JPL_FILE` (default `de441.eph`), used when the ephemeris is `jpl`. |
| `swisseph.engine` / `SWISSEPH_ENGINE` *(unreleased)* | Removed: there is one engine. |
| `swisseph.library`, `swisseph.on_ephemeris_fallback` *(unreleased)* | Kept: `SWISSEPH_LIBRARY`, `SWISSEPH_ON_FALLBACK` (`log` or `throw`; any other value now throws `InvalidArgumentException` instead of meaning `log`). |
| `swisseph.ephemeris_dir`, `swisseph.default_house_system`, `swisseph.timeout` | Kept. `timeout` now bounds the in-process calculation (checked between library calls, consumer time excluded). `default_house_system` now holds the `SWISSEPH_HOUSESYSTEM` letter as given; an unknown letter throws `InvalidArgumentException` instead of silently giving Placidus. Republish the config file, or replace `HouseSystems::tryFrom(...) ?? HouseSystems::PLACIDUS` by `env('SWISSEPH_HOUSESYSTEM', 'P')`. |

**A config file published by 0.x breaks the application at boot.** It starts with
`use DivineaLabs\Swisseph\Enums\EphOptions;` and builds `eph_options` from `EphOptions::tryFrom(...)`; the enum
no longer exists, so loading the config fails with `Class "DivineaLabs\Swisseph\Enums\EphOptions" not found`, on
every request and every artisan command (`vendor:publish` included, because the config loads first), and
Laravel's `post-autoload-dump` script (`package:discover`) fails the `composer update` itself. Fix it before
updating:

1. Delete `config/swisseph.php` (or move it aside), then run
   `php artisan vendor:publish --tag="laravel-swisseph-config" --force` to publish the 1.0 file.
2. If you had changed values, merge them into the new file: `ephemeris_dir`, `default_house_system` (now the
   plain `env('SWISSEPH_HOUSESYSTEM', 'P')`) and `timeout` keep their keys; `eph_options` becomes `ephemeris` and
   `calculation.*`; drop `executable`.
3. Run `php artisan swisseph:check`.

Without the published file nothing is needed: the package config is merged from its defaults.

### Calculation options

`EphOptions` and `withEphOptions()` are replaced by `DivineaLabs\Swisseph\Native\CalculationOptions`, passed to
any builder with `options()`. Without it, the builders read the config.

| `EphOptions` case (0.x) | `CalculationOptions` argument |
|---|---|
| `SWISS_TYPE` (`eswe`) | `ephemeris: EphemerisKind::SWISS` (default) |
| `JPL_TYPE` (`ejpl`) | `ephemeris: EphemerisKind::JPL` |
| `MOSHIER` (`emos`) | `ephemeris: EphemerisKind::MOSHIER` |
| `TRUE_POSITIONS` (`true`) | `truePositions: true` |
| `NO_NUTATION` (`nonut`) | `noNutation: true` |
| `NO_PRECESSION` (`j2000`) | `j2000: true` |
| `ICRS` (`icrs`) | `icrs: true` |
| `NO_ABERRATION` (`noaberr`) | `noAberration: true` |
| `NO_LIGHT_DEFLECTION` (`nodefl`) | `noDeflection: true` |
| `EPHEMERIS_PATH` (`edir`) | `swisseph.ephemeris_dir` in config |

To restore the 0.x results everywhere, set `SWISSEPH_TRUE_POSITIONS=true` and `SWISSEPH_NO_NUTATION=true`. For one
request:

```php
// @test
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\CalculationOptions;

$frame = Swisseph::positions()
    ->options(new CalculationOptions(truePositions: true, noNutation: true))
    ->get();
```

The event searches (rise/set, transits, eclipses, occultations, heliacal events, orbital elements) use only the
ephemeris of the options, as the library and swetest do.

### Dates

- Dates are **proleptic Gregorian** for every year, also before 15 October 1582 and BCE (astronomical numbering).
  0.x let swetest read dates before 1582 as Julian calendar dates: `setDateTime('1500-01-01')` (now `at()`) computed Julian
  1 January 1500 (Gregorian 10 January). For a Julian calendar date use
  `DivineaLabs\Swisseph\Support\Calendar::fromYmd($y, $m, $d, julian: true)`.
- `Support\SwetestCalendar` *(unreleased)* is removed; use `Support\Calendar` (`fromYmd()`, `julianDay()`,
  `fromJulianDay()`).
- Every instant in the results is a UTC `Carbon` with microseconds. 0.x rounded to swetest's printed precision
  (0.1 s for events).
- Events before the year 1000, before 1582 and BCE are returned (0.x dropped many of them).

### Positions

`Swisseph::positions()` returns the rewritten `PositionsBuilder`. Method by method:

| 0.x | 1.0 |
|---|---|
| `setDateTime($date, $tz = 'UTC')` | `at($dateTime, ?$timezone = null)`. A string is read in `$timezone` (UTC when null). A Carbon instance keeps its own time zone, and `$timezone` is then ignored. |
| `setLocation($lon, $lat, $place = null, $elevation = 0)` | `location(latitude: …, longitude: …, elevation: 0, place: null)`. Argument order changed, values validated (`InvalidLocationException`). |
| `setPlace($place)` | `location(..., place: $place)` |
| `selectBodies(PlanetBodySelection\|array\|string)` | `bodies(PlanetBody ...$bodies)`. Group selections (`DEFAULT_FACTORS`, `ALL_FACTORS`, `FICTITIOUS_FACTORS`, `DEFAULT_FACTORS_ASTEROIDS`): list the `PlanetBody` cases; no selection = the default set (Sun to Pluto, mean and true node, mean apogee). |
| `selectFixedStar($name)` | `stars(FixedStar\|string ...$stars)` |
| `selectAsteroid($number)` | `asteroids(Asteroid\|int ...$numbers)` |
| `selectMoon($number)` | `planetaryMoons(int ...$numbers)` |
| `selectComputedValue(ComputedValue ...)` | Removed. The values are on every frame: `siderealTime` (hours, needs a location), `deltaT` (seconds), `obliquity` (true, mean, nutation), `context->ayanamsha` (sidereal), `equationOfTime` (seconds). |
| *(selectors replaced each other)* | `bodies()`, `stars()`, `asteroids()`, `planetaryMoons()` add up, in call order, without duplicates. |
| `withProperties(AstroProperties ...)` | `with(Section ...)`; see [the column table below](#astroproperties-to-sections). |
| `withHouses(?HouseSystems)` | `houses(?HouseSystems)` |
| `setObserverPosition($position, ?$planet)` | `observer($position, ?$center)`. New `ObserverPosition::GEOCENTRIC` (default). |
| `withSidereal($mode)` | `sidereal($mode)` |
| `withSidereal($mode, eclipticPlaneProjection: …, solarSystemProjection: …)` | Removed, no replacement (the projections are not offered). |
| `withCustomSidereal($jd, $ayanamsha, $ayanamshaInUT = true, …)` | `siderealCustom($t0JulianDay, $ayanamshaAtT0)`. The reference date is always a UT Julian day; the TT variant and the projections are removed. |
| `differentialTo(PlanetBodySelection $ref)` | `relativeTo(PlanetBody $ref, Relation::DIFFERENCE)` |
| `midpointTo(PlanetBodySelection $ref)` | `relativeTo(PlanetBody $ref, Relation::MIDPOINT)` |
| `steps($count, $stepSize)` | `series($count, CarbonInterval\|float $step)`. The step is a fixed-length interval or a number of days, and negative steps go back. **Month and year steps (`mo`, `y`) are not supported**: they throw `InvalidArgumentException`, and so does a step shorter than a microsecond (zero included) for more than one frame. |
| `withEphOptions(EphOptions ...)` | `options(CalculationOptions)` |
| `get()` | `get(): AstroTimeFrame` (new shape) |
| `getSeries()` | `getSeries(): AstroTimeSeries`; new `cursor()` yields frames one at a time. |
| `build()`, `getCliCommand()`, `getPlace()`, `getLatitude()`, `getLongitude()`, `getHouseSystem()`, `getProperties()`, `getDate()` | Removed. |

New in 1.0: `nodesMethod(NodesMethod)`, `gauquelinMethod(GauquelinMethod)`, `atmosphere($pressureHpa,
$temperatureC)`, and the sections `HORIZONTAL`, `CARTESIAN`, `PHENOMENA`, `NODES`, `GAUQUELIN`.

Behaviour:

- Settings that depend on each other are checked when the computation starts (`get()`, `getSeries()`,
  `cursor()`). Without a location, `HORIZONTAL`, `HOUSE_POSITION`, `GAUQUELIN`, houses and a topocentric observer
  throw `LocationNotSetException`. `HOUSE_POSITION` needs `houses()`.
- Library errors throw `CalculationFailedException`: an unknown star, a missing asteroid or planetary-moon file.
  0.x returned swetest's row of meaningless numbers as a body.
- Values are full double precision. 0.x read swetest's printed decimals.
- No series length limit (swetest stopped at 36 525 lines).
- `getSeries()` without `series()` returns one frame.
- With a custom ayanamsha, `context->sidereal` is `null` (no `Sidereal` case describes it). `context->ayanamsha`
  and the `SEFLG_SIDEREAL` bit of `context->flags` tell it is sidereal.
- The frame obliquity and nutation are those of the date for every observer and zodiac.
- **Nodes** (`Section::NODES`) are `null` for bodies the library has no nodes and apsides of: lunar nodes and
  apsides, fictitious bodies, planetary moons, fixed stars.
- **Gauquelin sector** is `null` for a circumpolar body under the rise/set methods 2–5. It is measured from the
  horizon, so it is the same in sidereal, J2000 and ICRS frames. It is rejected for heliocentric, barycentric and
  planetocentric observers. 0.x passed every flag to swetest's sector, so sidereal shifted it.
- **House position** (`Section::HOUSE_POSITION`) is computed from the tropical position of date, so it is the same
  in sidereal, J2000 and ICRS frames, and it is rejected for heliocentric, barycentric and planetocentric observers.
  0.x (swetest `-sid`) placed the sidereal longitude against a tropical ARMC, about one ayanamsha off. A body
  the house system cannot place (Koch for a body off the ecliptic it treats as circumpolar, such as the mean
  apogee at mid latitudes; Placidus near the polar circles) has a `null` house position; the rest of the frame
  is computed. 0.x printed `0` for it (house 1 in a reader that floors the value). From 1.0.1; 1.0.0 failed the
  whole frame.
- **Atmosphere**: horizontal coordinates and the refracted Gauquelin methods both use `atmosphere()`, else the
  package default 1013.25 hPa and 15 °C. swetest's Gauquelin column used 0 °C. `atmosphere()` takes both values
  and rejects a pressure below 0 hPa, a temperature below -273.15 °C and NaN or infinite values
  (`InvalidArgumentException`); at 0 hPa the library estimates the pressure from the location's elevation.
- **Phenomena** for a heliocentric or barycentric observer are geocentric (the library computes them from the
  Earth). Phenomena and nodes are rejected for a planetocentric observer; phenomena for fixed stars.
- Relations (`relativeTo()`) apply to the ecliptic and equatorial sections only. swetest also related
  horizontal, cartesian and house positions.

#### AstroProperties to sections

| 0.x `AstroProperties` (swetest letter) | 1.0 |
|---|---|
| `LONGITUDE_*`, `LATITUDE_*`, `DISTANCE_DECIMAL_AU*`, speeds (`l`, `L`, `Z`, `b`, `B`, `R`, `r`, `s`, `S`, `ss`, `SS`) | `BodyPosition::$ecliptic` (always computed). Formatting (DMS, sign) is yours: `sign()`, `degreeInSign()`. |
| `DISTANCE_DECIMAL_KM` (`w`), `DISTANCE_DECIMAL_LIGHT_YEARS` (`W`) | `$ecliptic->distanceKm()`, `$ecliptic->distanceLightYears()` |
| `RIGHT_ASCENSION_*`, `DECLINATION_*` (`a`, `A`, `d`, `D`) | `Section::EQUATORIAL` (right ascension in degrees, not hours) |
| `MERIDIAN_DISTANCE` (`m`) | `$equatorial->meridianDistance($frame->houses->angles->armc)` |
| `AZIMUTH_*`, `ALTITUDE_*` (`i`, `I`, `h`, `H`, `k`, `K`) | `Section::HORIZONTAL` (`azimuth`, `trueAltitude`, `apparentAltitude`) |
| `ZENITH_DISTANCE` (`z`) | `$horizontal->zenithDistance()` |
| `HOUSE_NUMBER_DECIMAL` (`j`), `HOUSE_POSITION_DEGREES*` (`g`, `G`) | `Section::HOUSE_POSITION` (the `j` value, 1.0–12.999; degrees = (value − 1) × 30) |
| `COORDINATES_ECLIPTICAL` / `_EQUATORIAL` (`X`, `x`) | `Section::CARTESIAN` |
| `UNIT_VECTOR_*` (`U`, `u`) | Removed; normalise the cartesian vector. |
| `NODES_*`, `APSIDES_*` (`n`, `N`, `f`, `F`) | `Section::NODES` with `nodesMethod(NodesMethod::MEAN\|OSCULATING\|OSCULATING_BARYCENTRIC)` |
| `PHASE_ANGLE`, `PHASE`, `ELONGATION`, `APPARENT_DIAMETER`, `MAGNITUDE` (`+`, `-`, `*`, `/`, `=`) | `Section::PHENOMENA` |
| `RELATIVE_DISTANCE` (`q`) | Removed, no replacement. |
| `YEAR*`, `ABSOLUTE_JUL_DATE`, `DATE_*` (`y`, `Y`, `J`, `T`, `t`) | `$frame->at`, `$frame->julianDayUt`, `$frame->julianDayEt` |
| `PLANET_INDEX`, `PLANET_NAME` (`p`, `P`) | `BodyPosition::$body` (`BodyRef`: kind, id, name, key) |
| Gauquelin sectors via `withHouses(GAUQUELIN_36_SECTORS)` | `houses(HouseSystems::GAUQUELIN_36_SECTORS)` gives 36 cusps; `Section::GAUQUELIN` the sector of each body. |

### Houses

- `HouseCusps` replaces the house rows (`HouseData` / `HousePropertyData`): `requested` and `used` system, `cusps`
  (1–12, or 1–36 for Gauquelin), `cuspSpeeds`, and `Angles` (`ascendant`, `mc`, `armc`, `vertex`,
  `equatorialAscendant`, `coAscendantKoch`, `coAscendantMunkasey`, `polarAscendant`, `speeds`).
- When a system cannot be computed at the latitude (Placidus, Koch… inside the polar circles), the library
  computes Porphyry. 1.0 reports it as `used === HouseSystems::PORPHYRY` (`fellBack()`), not as a message row.
- New: `Swisseph::housePosition($eclipticLongitude, $eclipticLatitude, $at, GeoPosition $location, HouseSystems
  $system, ?Sidereal $sidereal, ?CalculationOptions $options)`, the house of any ecliptic point of date.
- `House` (enum) is unchanged. `HouseData::house()` is gone with `HouseData`.

### Risings and meridian transits

`RisingsBuilder`:

| 0.x | 1.0 |
|---|---|
| `setLocation($lon, $lat, $elev)` | `location(latitude: …, longitude: …, elevation: 0)`. A location is **required**: 0.x silently used Greenwich, 1.0 throws `LocationNotSetException`. |
| `setAtmosphericModel($pressure, $temp, $humidity, $visibility)` | `atmosphere($pressureHpa, $temperatureC)` (validated; default 1013.25 hPa, 15 °C). Humidity and visibility never reached the rise/set calculation. |
| `searchBackward()`, `setStepDays()`, `setObserverModel()`, `setOpticalModel()` | Removed: swetest ignored them for rise/set, so they were no-ops. |
| `setWindowDays()`, `anchorToLocalMidnight()` | Removed: the whole day is always searched, and a local day always starts at local midnight. |
| `withEphOptions()` | `options(CalculationOptions)` (only the ephemeris applies). |
| `buildWithQuery()`, `build()`, `getCliCommand()` | Removed. |
| `setDateTime($date, $tz)` | `at($dateTime, ?$timezone = null)`: same day rules. A string with its own UTC offset is now that instant, converted to `$timezone` (0.x took the date as written). |
| `setDiscMode($mode)` | `discMode($mode)` |
| `setRiseBody($body)` | `body($body)` (default the Sun) |
| `getRiseSetEvents($body = null, $strict = false)` | `body($body)->get(strict: $strict)` |
| `getSunEvents($strict = false)` | `get(strict: $strict)` (the Sun is the default body) |
| `getRiseSetEventsForBodies($bodies, $strict = false)` | `getMany($bodies, strict: $strict)` |
| `withoutRefraction()` | Unchanged. |

- A day with only a rise or only a set now returns that event. 0.x dropped such days, e.g. a Moon day without a
  rise.
- A local day runs from local midnight to the next: 23 or 25 hours on a DST change.
- `RiseSetResult`, `RiseSetEvent` and `RiseSetBatchResult` keep their fields; `RiseSetResult` takes the latitude
  before the longitude (see Data below).
- `PlanetBody::INTP_APOG` is accepted. `EARTH`, `ECL_NUT` and `NPLANETS` throw `UnsupportedEventBodyException`.

`MeridianTransitBuilder`:

| 0.x | 1.0 |
|---|---|
| `at($lon, $lat, $elev)` | `location(latitude: …, longitude: …, elevation: 0)` |
| `backward()` | Removed (swetest ignored it). |
| `count(0)` = swetest's default 20 | `count()` must be ≥ 1, else `InvalidStepCountException`. |
| `from()` required (swetest prompted "Date ?" and returned nothing) | `from()` defaults to now; accepts `CarbonInterface` or a UTC string. |
| `build()`, `getCliCommand()` | Removed. |
| `MeridianGeoPositionNotSetException` | `LocationNotSetException` |

- `count($n)` always returns `$n` complete pairs. 0.x could return `$n − 1` when the search started between an
  upper and a lower transit.
- `RisingsBuilder` and `MeridianTransitBuilder` are no longer `final`.

### Eclipses and occultations

| 0.x | 1.0 |
|---|---|
| `EclipsesBuilder::local($lon, $lat, $elev)` | `local(latitude: …, longitude: …, elevation: 0)` (validated) |
| `OccultationsBuilder::local($lon, $lat, $elev)` | `local(latitude: …, longitude: …, elevation: 0)` (validated) |
| `count(0)` = swetest's 20 | `count()` must be ≥ 1, else `InvalidStepCountException`. |
| `OccultationsBuilder::from()` required | Defaults to now; accepts `CarbonInterface`. |
| `build()`, `getCliCommand()`, `withEphOptions()` | Removed; `options(CalculationOptions)` (only the ephemeris applies). |
| `makeWith(EclipsesBuilder::class, ['executor' => …])` | Removed: no executor, no parser seams. |

Results:

- Full precision. Maxima and contacts are exact to the microsecond (0.x: 0.1 s). Magnitudes, ΔT, durations and
  the place of maximum are no longer rounded to swetest's printed decimals.
- Contacts carry their real date. 0.x put every contact on the date of the maximum, which was wrong across
  midnight UT. A contact the library does not have is `null`.
- Global occultations: `centrality` is `CENTRAL` or `NON_CENTRAL` (partial = non-central), and `duration` is set
  for central ones (at the place of maximum). In 0.x it was always null. When the local circumstances at the
  place of maximum fall more than two days from the global maximum, `duration` stays null.
- Library errors throw `CalculationFailedException` where 0.x returned an empty collection. Examples: an unknown
  star, or a star the Moon never occults ("occultation never occurs: star Sirius,alCMa has ecl. lat. -39.6").
- An occultation search ends after 20 000 lunar cycles (swetest's limit) without enough events. It then returns
  what it found, possibly fewer than `count()`. Eclipse and heliacal searches have no such cycle limit: they run
  until `count()` events are found, and a library error (for example "no heliacal date found within 5 synodic
  periods") throws instead.
- Not reproduced from swetest: the global solar eclipse retries with an uninitialised altitude (sea level is
  used), `-occult -p1` meaning Mercury (the Moon is rejected), and a star name carried into the next search.

### Heliacal events and orbital elements

`HeliacalBuilder`:

| 0.x | 1.0 |
|---|---|
| `at($lon, $lat, $elev)` | `location(latitude: …, longitude: …, elevation: 0)` |
| `from($date)` (the day only) | `from($dateTime)`: an instant (string = UTC), default now. 0.x without `from()` made swetest prompt and return nothing. |
| `count()` | ≥ 1, else `InvalidStepCountException`. |
| `forBody(PlanetBody::SUN)` and other bodies | Only the Moon and Mercury to Neptune; anything else throws `UnsupportedEventBodyException` at once. |
| `forStar('')` | Throws `InvalidArgumentException`. |
| `get()` without a target (swetest used the Sun and failed) | Throws `HeliacalTargetNotSetException`. |
| `HeliacalGeoPositionNotSetException` | `LocationNotSetException` |
| `withAtmosphere($pressure, $temp, $humidity, $visibility)` | `atmosphere(pressureHpa: …, temperatureC: …, humidityPercent: 40.0, visualRangeKm: 0.0)`, as `atmosphere()` of positions and risings; values validated (`InvalidArgumentException`). |
| `build()`, `getCliCommand()` | Removed; `options()` added. |

- Library errors throw `CalculationFailedException`: an unknown star, or "no heliacal date found within 5
  synodic periods" (e.g. Neptune at 52° N). 0.x returned the events found before the error and dropped the
  message. A `count() > 1` run that fails part-way now throws, and the earlier events are lost.
- `HeliacalEventData`: `julianDay` and `durationMinutes` have full precision (0.x: 5 and 1 printed decimals).
  Times are exact instants. Dates before 1000 and BCE work.

`OrbitalElementsBuilder`:

- `from()` is a **UT instant**. 0.x computed for the day at 00:00 **TT** and ignored the time, so results now
  differ by ΔT (about 69 s today, hours in antiquity). Without `from()` the instant is now; 0.x failed.
- `forBody()` rejects the Sun, `ECL_NUT`, `NPLANETS`, the mean and true node, the mean, osculating and
  interpolated apogee and the interpolated perigee (`UnsupportedEventBodyException`). In 0.x these failed later
  with a library or parse error.
- `options()` added (ephemeris only); `build()` and `getCliCommand()` removed.
- `OrbitalElementsData::$timePericenterCivil` (swetest's TT date string) is replaced by
  `$timePericenterAt` (`Carbon`, UT). `$timePericenterJd` stays (TT). All values have full precision.

### Crossings (new)

`Swisseph::crossings()` finds when the Sun, the Moon or a planet (heliocentric) reaches a longitude, and when
the Moon crosses its node. There is nothing to migrate; it replaces scanning positions for ingresses.

### Exceptions

| 0.x | 1.0 |
|---|---|
| `Symfony\Component\Process\Exception\ProcessTimedOutException` | `DivineaLabs\Swisseph\Exceptions\CalculationTimedOutException` (`swisseph.timeout`, checked between library calls) |
| Errors printed by swetest, returned as data or empty results | `CalculationFailedException` with the library's message (`Native\SwissEphException` extends it) |
| Silent fallback to the Moshier ephemeris | Logged once per message (`on_ephemeris_fallback=log`) or `EphemerisFallbackException` (`throw`) |
| *(none)* | `Native\FfiUnavailableException` at the first calculation when the library cannot be loaded |
| `MeridianGeoPositionNotSetException`, `HeliacalGeoPositionNotSetException` | `LocationNotSetException` (an `InvalidArgumentException`) |
| `InvalidEphOptionPassedException`, `InvalidPropertyPassedException` | Removed with `EphOptions` and `AstroProperties`. |
| `InvalidPlanetBodySelectionException::notEnum()`, `::invalidValue()` | Replaced by `::emptyStarName()`, `::nonPositiveNumber()` (empty star name, asteroid or moon number ≤ 0). |
| *(none)* | `InvalidLocationException` (latitude, longitude or elevation out of range), `HeliacalTargetNotSetException`, `CrossingTargetNotSetException`, `UnsupportedEventBodyException` |
| `CalculationFailedException::fromSwetest()` *(unreleased)* | Removed. |

### Removed classes, enums and methods

- **Data**: `PlanetBodyData`, `PlanetBodyPropertyData`, `HouseData`, `HousePropertyData`, `SwissephCommand`.
- **Enums**: `AstroProperties`, `ComputedValue`, `EphOptions`, `PlanetBodySelection`.
- **Support**: `Support\Command\SwissephExecutor`, `Support\Concerns\ResolvesSwissephEnvironment`, every parser
  (`PositionsParser`, `RiseParser`, `RiseQuery`, `MeridianTransitParser`, `EclipseParser`,
  `OccultationParser`, `HeliacalParser`, `OrbitalElementsParser`). *(Unreleased:)* `Support\Engine\EngineResolver`,
  `Support\Engine\Pipeline`, `Support\Concerns\SelectsEventBody`, `Support\SwetestCalendar`, and everything
  under `Support\Ffi\` except `Deadline`, `LoggedFallbacks` and `ReportsEphemerisFallback`.
- **Enum methods**: `EclipseType::fromToken()`, `EclipseType::isTypeToken()`, `OccultationType::fromToken()`,
  `HeliacalEventType::fromLabel()`, `HeliacalEventType::phrase()` (they read swetest text).
- **Faking**: binding a fake `SwissephExecutor` no longer intercepts anything. Run the real library in tests
  (a frame takes a fraction of a millisecond), or mock the facade. The builders are fluent, so stub the whole
  chain your code calls, with a real frame or event as the result (they are `final readonly`, so Mockery cannot
  mock them): `Swisseph::shouldReceive('positions->at->houses->get')->once()->andReturn($frame)`. A call the
  chain does not list is not stubbed and fails the test. Replace the service itself with
  `app()->bind(\DivineaLabs\Swisseph\Swisseph::class, …)` and `Swisseph::clearResolvedInstance('swisseph')`.
  `Native\Library` is the container singleton that owns the library handle: it is not a seam for results (tests
  that change `swisseph.ephemeris_dir` between calls need no new instance, it is applied on every call). The
  README, "Testing", has a runnable example.

New enums: `Section`, `Relation`, `NodesMethod`, `GauquelinMethod`, `EphemerisKind`, `BodyKind`, `ZodiacSign`,
`ObserverPosition::GEOCENTRIC`. *(Unreleased, kept:)* `Centrality`, `OccultationVisibility`,
`OccultationType::HYBRID`.

### Data and `toArray()` shape

`AstroTimeFrame` and `AstroTimeSeries` are plain `final readonly` classes (no `spatie/laravel-data`), built from
typed parts. Their `toArray()` uses snake_case keys. The 0.x JSON shape is not kept.

0.x frame:

```json
{"id": null, "place": "Warsaw", "date": "…", "longitude": 21.0122, "latitude": 52.2297, "house_system": "P",
 "planet_bodies": [{"planet_body": {"index": 0, "name": "Sun"}, "properties": [{"label": "…", "property": "longitude_decimal", "value": 268.5648}]}],
 "houses": [{"house": {"index": 1, "name": "House 1"}, "properties": […]}]}
```

1.0 frame (abridged; full example in the README, "Serialisation"):

```json
{"at": "2026-12-20T11:00:00.000000+00:00", "julian_day_ut": 2461394.958, "julian_day_et": 2461394.959, "delta_t": 69.13,
 "location": {"latitude": 52.2297, "longitude": 21.0122, "elevation": 100, "place": "Warsaw"},
 "context": {"observer": "geo", "center": null, "sidereal": null, "ayanamsha": null, "flags": 258, "ephemeris": "swiss"},
 "obliquity": {"true": 23.4377, "mean": 23.4358, "nutation_longitude": 0.0027, "nutation_obliquity": 0.0019},
 "sidereal_time": 18.337, "equation_of_time": 147.05,
 "bodies": {"sun": {"body": {"kind": "planet", "id": 0, "name": "SUN", "key": "sun"},
                    "ecliptic": {"longitude": 268.5648, "latitude": 0.0002, "distance": 0.9838, "longitude_speed": 1.0179, "latitude_speed": 0.0, "distance_speed": -0.0001},
                    "equatorial": null, "horizontal": null, "cartesian": null, "house_position": null, "phenomena": null, "nodes": null, "gauquelin_sector": null}},
 "houses": {"requested": "P", "used": "P", "cusps": {"1": 12.4187, "…": "…"}, "cusp_speeds": {"…": "…"}, "angles": {"ascendant": 12.4187, "mc": 274.6451, "…": "…"}}}
```

Mapping:

| 0.x | 1.0 |
|---|---|
| `date` | `at` (UTC, ISO 8601 with microseconds); `julian_day_ut`, `julian_day_et`, `delta_t` (seconds) |
| `place`, `latitude`, `longitude` | `location` (null without a location) |
| `house_system` | `houses.requested` / `houses.used` |
| `planet_bodies[]` (list) | `bodies` (object keyed by body key: `sun`, `mean_node`, `star:Spica`, `asteroid:433`, `moon:9501`) |
| `planet_body.index` / `.name` | `body.id` / `body.name` (`id` is the `PlanetBody` value, the star name, or the asteroid/moon number; `name` is the case name for planets) |
| `properties[].property` / `.value` | Named fields per section (`ecliptic.longitude`, `equatorial.right_ascension`, …), always floats |
| `houses[]` rows | `houses.cusps` (`"1"`…`"12"`) and `houses.angles` |
| `id` | Removed |

Body keys are the lowercase `PlanetBody` case name (`mean_apog`, not the `slug()` `mean_apogee`).

`AstroTimeSeries`: `frames` is a list of `AstroTimeFrame`. `at()` takes a `CarbonInterface` (0.x: swetest's
timestamp string). `toArray()` is a list of frames. It is `Countable` and iterable.

The event Data classes (`EclipseEventData`, `OccultationEventData`, `RiseSetResult`, `MeridianTransitData`,
`HeliacalEventData`, `OrbitalElementsData` and their parts) are still `spatie/laravel-data` objects with the same
fields, except `OrbitalElementsData::$timePericenterAt` (above). Their values changed as described in the
sections above. `EclipseLocation`, `OccultationLocation` and `RiseSetResult` take the latitude before the
longitude in their constructors (and `toArray()` lists it first), like every method in 1.0.
