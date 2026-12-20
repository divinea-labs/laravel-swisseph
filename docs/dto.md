# Data reference

The objects the builders return. Conventions:

- Angles in degrees, distances in AU, speeds per day, unless stated otherwise. All numbers are `float` with the
  library's full precision.
- Instants are `Carbon` in UTC. In `toArray()` they are ISO 8601 strings with microseconds
  (`2026-12-20T11:00:00.000000+00:00`).
- **Nullable** fields are marked `?`. A section of a body that was not requested is `null`.
- Field names and `toArray()` keys are part of the public contract: renaming or removing one, or changing its type
  or meaning, is a breaking change. Adding a field is not.

The positions classes (namespace `DivineaLabs\Swisseph\Data` and `…\Data\Frame`) are plain `final readonly` PHP
classes; their `toArray()` keys are the snake_case form of the property names. The event classes are
`spatie/laravel-data` objects; their `toArray()` keys are the property names.

---

## Positions

### AstroTimeFrame

`Data\AstroTimeFrame`, returned by `PositionsBuilder::get()`.

| Property | `toArray()` key | Type | Description |
|---|---|---|---|
| at | `at` | Carbon | The instant (UTC). |
| julianDayUt | `julian_day_ut` | float | Julian day, UT. |
| julianDayEt | `julian_day_et` | float | Julian day, TT (ephemeris time). |
| deltaT | `delta_t` | float | ΔT = TT − UT, **seconds**. |
| location | `location` | ?GeoPosition | The observer's place, when `location()` was set. |
| context | `context` | FrameContext | How the frame was computed. |
| obliquity | `obliquity` | Obliquity | Obliquity and nutation of the date. |
| siderealTime | `sidereal_time` | ?float | Local apparent sidereal time, **hours** [0, 24); null without a location. |
| equationOfTime | `equation_of_time` | ?float | Local apparent minus local mean time, **seconds**. |
| bodies | `bodies` | array<string, BodyPosition> | Keyed by `BodyRef::key()`. |
| houses | `houses` | ?HouseCusps | When `houses()` was set. |

`body(PlanetBody|string $keyOrBody): ?BodyPosition` looks a body up by case or key.

### AstroTimeSeries

`Data\AstroTimeSeries`, returned by `PositionsBuilder::getSeries()`. `Countable` and iterable.

| Member | Description |
|---|---|
| `frames` | `list<AstroTimeFrame>`, in time order. |
| `at(CarbonInterface $instant): ?AstroTimeFrame` | The frame at exactly that instant. |
| `first()`, `last()` | First and last frame, or null. |
| `toArray()` | List of the frames' arrays. |

### GeoPosition

`Data\Frame\GeoPosition`. `GeoPosition::validated($latitude, $longitude, $elevation = 0, $place = null)` checks
latitude −90…90, longitude −180…180 (east positive), elevation −500…25 000 m (`InvalidLocationException`).

| Property | Key | Type |
|---|---|---|
| latitude | `latitude` | float |
| longitude | `longitude` | float |
| elevation | `elevation` | float (metres) |
| place | `place` | ?string |

### FrameContext

`Data\Frame\FrameContext`.

| Property | Key | Type | Description |
|---|---|---|---|
| observer | `observer` | ObserverPosition | `toArray()`: the enum value (`geo`, `topo`, `hel`, `bary`, `pc`). |
| center | `center` | ?PlanetBody | Centre body of a planetocentric observer; `toArray()`: the case name. Fixed stars stay geocentric under it; planets, also a relation reference, are seen from the centre. |
| sidereal | `sidereal` | ?Sidereal | Sidereal mode; null for tropical **and for a custom ayanamsha**; `toArray()`: the case name. |
| ayanamsha | `ayanamsha` | ?float | Whenever the positions are sidereal (also a custom ayanamsha). |
| flags | `flags` | int | The `SEFLG_*` bits passed to the library. |
| ephemeris | `ephemeris` | EphemerisKind | The ephemeris actually used (`swiss`, `jpl`, `moshier`): differs from the requested one after a fallback. |

### Obliquity

`Data\Frame\Obliquity`: obliquity and nutation of the date, the same for every observer and zodiac.

| Property | Key |
|---|---|
| true | `true` |
| mean | `mean` |
| nutationLongitude | `nutation_longitude` |
| nutationObliquity | `nutation_obliquity` |

### BodyPosition

`Data\Frame\BodyPosition`. Only `ecliptic` is always set.

| Property | Key | Type | Section |
|---|---|---|---|
| body | `body` | BodyRef | |
| ecliptic | `ecliptic` | EclipticCoordinates | always |
| equatorial | `equatorial` | ?EquatorialCoordinates | `EQUATORIAL` |
| horizontal | `horizontal` | ?HorizontalCoordinates | `HORIZONTAL` |
| cartesian | `cartesian` | ?CartesianCoordinates | `CARTESIAN` |
| housePosition | `house_position` | ?float | `HOUSE_POSITION`: 1.0 ≤ x < 13.0 (< 37.0 for Gauquelin sectors); null when the house system cannot place the body |
| phenomena | `phenomena` | ?Phenomena | `PHENOMENA`; geocentric (topocentric with a topocentric observer), also under a heliocentric or barycentric observer |
| nodes | `nodes` | ?NodesApsides | `NODES`; **null** for bodies without nodes and apsides (lunar nodes and apsides, fictitious bodies, planetary moons, fixed stars) |
| gauquelinSector | `gauquelin_sector` | ?float | `GAUQUELIN`: 1.0 ≤ x < 37.0; **null** for a circumpolar body under the rise/set methods 2–5 |

### BodyRef

`Data\Frame\BodyRef`.

| Property | Key | Description |
|---|---|---|
| kind | `kind` | `BodyKind` value: `planet`, `fixed_star`, `asteroid`, `moon`, `fictitious`. |
| id | `id` | The `PlanetBody` value, the star name, or the asteroid / planetary-moon number. |
| name | `name` | The `PlanetBody` case name (`SUN`), the star name, or the number as a string. |
| — | `key` | `key()`: `sun`, `mean_node`, `star:Spica`, `asteroid:433`, `moon:9501` (planets: the lowercase case name). |

### EclipticCoordinates

`Data\Frame\EclipticCoordinates`. Keys: `longitude`, `latitude`, `distance`, `longitude_speed`, `latitude_speed`,
`distance_speed`.

Helpers: `sign(): ZodiacSign`, `degreeInSign()`, `isRetrograde()` (longitude speed < 0), `distanceKm()`,
`distanceLightYears()`.

### EquatorialCoordinates

`Data\Frame\EquatorialCoordinates`. Keys: `right_ascension` (degrees), `declination`, `distance`,
`right_ascension_speed`, `declination_speed`, `distance_speed`.

Helper: `meridianDistance(float $armc)`: ARMC − RA in [−180, 180).

### HorizontalCoordinates

`Data\Frame\HorizontalCoordinates`. Keys: `azimuth` (from south, through west, as the library returns it),
`true_altitude`, `apparent_altitude` (refracted with the request's atmosphere, default 1013.25 hPa and 15 °C).

Helpers: `zenithDistance()` (90° − true altitude), `isAboveHorizon()` (apparent altitude > 0).

### CartesianCoordinates

`Data\Frame\CartesianCoordinates`. Keys: `ecliptic` and `equatorial`, each `{x, y, z, dx, dy, dz}` (AU, AU/day).

### Phenomena

`Data\Frame\Phenomena`. Keys: `phase_angle`, `phase` (illuminated fraction), `elongation`, `apparent_diameter`,
`magnitude`. Geocentric also when the observer is heliocentric or barycentric.

### NodesApsides

`Data\Frame\NodesApsides`. Keys: `ascending`, `descending`, `perihelion`, `aphelion`, each an
`EclipticCoordinates` array.

### HouseCusps

`Data\Frame\HouseCusps`.

| Property | Key | Description |
|---|---|---|
| requested | `requested` | The `HouseSystems` asked for (value, e.g. `P`). |
| used | `used` | The system computed: `PORPHYRY` when the library could not compute the requested one (polar latitudes). `fellBack()` is true then. |
| cusps | `cusps` | `array<int, float>` 1-based: 1–12, or 1–36 for Gauquelin sectors. `cusp(int $n)`. |
| cuspSpeeds | `cusp_speeds` | Same keys, degrees/day. |
| angles | `angles` | Angles. |

### Angles

`Data\Frame\Angles`. Keys: `ascendant`, `mc`, `armc`, `vertex`, `equatorial_ascendant`, `co_ascendant_koch`,
`co_ascendant_munkasey`, `polar_ascendant`, `speeds` (the eight speeds in that order, degrees/day).

### HousePosition

`Data\HousePosition`, returned by `Swisseph::housePosition()`. Keys: `value` (1.0 ≤ x < 13.0, < 37.0 for
Gauquelin sectors), `requested`, `used` (`HouseSystems` values). `fellBack()`. A point the house system cannot
place throws `Native\HousePositionFailedException` (a `CalculationFailedException`).

### CrossingData

`Data\CrossingData`, returned by `CrossingsBuilder::first()` / `next()`.

| Property | Key | Description |
|---|---|---|
| at | `at` | The instant of the crossing (UTC). |
| julianDayUt | `julian_day_ut` | Its Julian day (UT). |
| longitude | `longitude` | Node crossing: the Moon's ecliptic longitude; null otherwise. |
| latitude | `latitude` | Node crossing: the Moon's ecliptic latitude (within 1 mas of 0); null otherwise. |

---

## Events

`spatie/laravel-data` objects; `toArray()` keys are the property names below.

### EclipseCollection / EclipseEventData

`EclipseCollection`: `all()`, `first()`, `count()`, `solarOnly()`, `lunarOnly()`.

`EclipseEventData`: `kind` (EclipseKind), `type` (EclipseType), `scope` (EclipseScope), `maxAt` (Carbon),
`julianDay` (UT), `deltaT` (seconds), `magnitudes` (EclipseMagnitudes: `primary`, `secondary`, `?tertiary`),
`saros` (SarosSeries: `series`, `member`), `contacts` (EclipseContacts), `?location` (EclipseLocation:
`latitude`, `longitude` of the maximum; global), `?coreShadowKm`, `?duration` (seconds), `?centrality`
(Centrality; global solar). Helpers: `isSolar()`, `isLunar()`, `isTotal()`, `isLocal()`.

`EclipseContacts`: `?penumbralStart`, `?partialStart`, `?centralStart`, `?centralEnd`, `?partialEnd`,
`?penumbralEnd`. Each contact is an exact instant with its own date; null when the eclipse has no such contact.

### OccultationCollection / OccultationEventData

`OccultationCollection`: `all()`, `first()`, `count()`.

`OccultationEventData`: `type` (OccultationType), `?centrality` (global), `scope`, `maxAt`, `julianDay`,
`deltaT`, `magnitude`, `?coreShadowKm` (global), `contacts` (OccultationContacts: `?exteriorStart`,
`?interiorStart`, `?interiorEnd`, `?exteriorEnd`), `?location` (OccultationLocation: `latitude`, `longitude` of the maximum; global), `?duration` (seconds:
locally how long the body stays covered; globally the same at the place of maximum for a central occultation),
`?visibility` (OccultationVisibility, local, not for the Sun; null = at night). Helpers: `isLocal()`, `isTotal()`.

### RiseSetResult / RiseSetEvent / RiseSetBatchResult

`RiseSetResult`: `body`, `utcDate`, `?localDate`, `?timezone` (null for a UTC day), `latitude`, `longitude`,
`elevation`, `discMode`, `events` (list of RiseSetEvent, in time order), `riseFound`, `setFound`. Helpers:
`rise()`, `set()`, `dayLength(): ?CarbonInterval`.

`RiseSetEvent`: `body`, `type` (RiseSetEventType), `utcAt`, `utcDate`, `?localAt`, `?localDate`.

`RiseSetBatchResult`: `results` keyed by `PlanetBody` value; `forBody()`, `all()`.

### MeridianTransitCollection / MeridianTransitData

`MeridianTransitCollection`: `all()`, `first()`, `count()`.

`MeridianTransitData`: `body`, `upperTransitAt`, `lowerTransitAt`, `date` (Y-m-d, UTC, of the upper transit).

### HeliacalCollection / HeliacalEventData

`HeliacalCollection`: `all()`, `first()`, `count()`, `ofType(HeliacalEventType)`.

`HeliacalEventData`: `body` (the library's name, or the star name as given), `type`, `at`, `julianDay` (UT),
`optimumAt`, `endAt`, `durationMinutes`.

### OrbitalElementsData

Osculating elements relative to the mean ecliptic J2000: `body`, `semiAxis` (AU), `eccentricity`, `inclination`,
`ascendingNode`, `argPericenter`, `pericenter`, `meanLongitude`, `meanAnomaly`, `eccentricAnomaly`,
`trueAnomaly`, `timePericenterJd` (TT), `timePericenterAt` (Carbon, UT), `distPericenter`, `distApocenter`
(AU), `meanDailyMotion`, `siderealPeriodYears`, `tropicalPeriodYears`, `synodicCycleDays`.
