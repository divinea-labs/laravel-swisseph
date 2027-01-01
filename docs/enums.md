# Enums Reference

This file documents all enums available in the package (as of current code).
It is intended for:
- documentation reference
- AI-assisted refactoring
- static analysis / contract clarity

Conventions:
- **Case** = PHP enum case name
- **Value** = the backing value (the Swiss Ephemeris constant or code where there is one)
- **Name** = human-readable label from `getName()` (where available)

Removed in 1.0: `AstroProperties`, `ComputedValue`, `EphOptions`, `PlanetBodySelection` (see
[UPGRADE.md](../UPGRADE.md)).

---

## Asteroid (int)

Namespace: `DivineaLabs\Swisseph\Enums\Asteroid`  
Purpose: Curated set of commonly-used named asteroids and TNOs. Value = MPC number (the library's body number is `SE_AST_OFFSET` + it). Ceres/Pallas/Juno/Vesta/Chiron/Pholus are not here — they have Swiss Ephemeris constants and live in `PlanetBody`. Any other MPC number from `ephe/seasnam.txt` may be passed to `PositionsBuilder::asteroids()` as a raw int.

| Case | Value (MPC) | Name (`getName()`) |
|---|---:|---|
| EROS | 433 | Eros |
| PSYCHE | 16 | Psyche |
| SAPPHO | 80 | Sappho |
| AMOR | 1221 | Amor |
| LILITH | 1181 | Lilith |
| HYGIEA | 10 | Hygiea |
| APOLLO | 1862 | Apollo |
| ICARUS | 1566 | Icarus |
| ATEN | 2062 | Aten |
| CRUITHNE | 3753 | Cruithne |
| POSEIDON | 4341 | Poseidon |
| QUAOAR | 50000 | Quaoar |
| HIDALGO | 944 | Hidalgo |
| NESSUS | 7066 | Nessus |
| HEKATE | 100 | Hekate |
| NEMESIS | 128 | Nemesis |
| FORTUNA | 19 | Fortuna |
| URANIA | 30 | Urania |
| HEKTOR | 624 | Hektor |
| CHAOS | 19521 | Chaos |
| SEDNA | 90377 | Sedna |
| ERIS | 136199 | Eris |
| ORCUS | 90482 | Orcus |
| VARUNA | 20000 | Varuna |

---

## FixedStar (string)

Namespace: `DivineaLabs\Swisseph\Enums\FixedStar`  
Purpose: Curated set of commonly-used fixed stars. Value = Swiss Ephemeris catalog name (the name the library looks up in `sefstars.txt`). Any other star from `ephe/sefstars.txt` may still be passed to the selectors as a raw string.

| Case | Value | Name (`getName()`) | Mag |
|---|---|---|---:|
| SIRIUS | Sirius | Sirius | -1.46 |
| CANOPUS | Canopus | Canopus | -0.74 |
| RIGIL_KENTAURUS | Bungula | Rigil Kentaurus | -0.10 |
| ARCTURUS | Arcturus | Arcturus | -0.05 |
| VEGA | Vega | Vega | 0.03 |
| CAPELLA | Capella | Capella | 0.08 |
| RIGEL | Rigel | Rigel | 0.13 |
| PROCYON | Procyon | Procyon | 0.37 |
| BETELGEUSE | Betelgeuse | Betelgeuse | 0.42 |
| ACHERNAR | Achernar | Achernar | 0.46 |
| ALTAIR | Altair | Altair | 0.76 |
| ACRUX | Acrux | Acrux | 0.81 |
| ALDEBARAN | Aldebaran | Aldebaran | 0.86 |
| ANTARES | Antares | Antares | 0.91 |
| SPICA | Spica | Spica | 0.97 |
| POLLUX | Pollux | Pollux | 1.14 |
| FOMALHAUT | Fomalhaut | Fomalhaut | 1.16 |
| DENEB | Deneb | Deneb | 1.25 |
| REGULUS | Regulus | Regulus | 1.40 |
| CASTOR | Castor | Castor | 1.58 |
| BELLATRIX | Bellatrix | Bellatrix | 1.64 |
| ALGOL | Algol | Algol | 2.12 |
| ALPHECCA | Alphecca | Alphecca | 2.24 |
| ALCYONE | Alcyone | Alcyone | 2.87 |
| POLARIS | Polaris | Polaris | 2.02 |
| ALPHARD | Alphard | Alphard | 1.97 |
| HAMAL | Hamal | Hamal | 2.01 |
| ALPHERATZ | Alpheratz | Alpheratz | 2.06 |
| RASALHAGUE | Rasalhague | Rasalhague | 2.07 |
| DENEBOLA | Denebola | Denebola | 2.13 |
| MENKAR | Menkar | Menkar | 2.53 |
| ZUBENELGENUBI | Zubenelgenubi | Zubenelgenubi | 2.75 |
| ZUBENESHAMALI | Zubeneshamali | Zubeneshamali | 2.62 |
| VINDEMIATRIX | Vindemiatrix | Vindemiatrix | 2.79 |
| MARKAB | Markab | Markab | 2.48 |
| SCHEAT | Scheat | Scheat | 2.42 |
| ALGENIB | Algenib | Algenib | 2.84 |
| SADALMELEK | Sadalmelek | Sadalmelek | 2.94 |
| MIRFAK | Mirfak | Mirfak | 1.79 |
| WEZEN | Wezen | Wezen | 1.84 |
| ALNILAM | Alnilam | Alnilam | 1.69 |
| MIRZAM | Mirzam | Mirzam | 1.97 |
| MIRA | Mira | Mira | var. |
| GALACTIC_CENTER | Galactic Center | Galactic Center | — |

### Bodies outside the curated set

`FixedStar` and `Asteroid` cover the common cases only. For anything else, pass the raw value — the selectors accept it directly:

- Fixed stars: any traditional name, Bayer/Flamsteed designation (e.g. `,alTau`), or line number from `ephe/sefstars.txt` (shipped with the Swiss Ephemeris data). Name matching is case-insensitive and whitespace is ignored.
- Asteroids: any MPC number from `ephe/seasnam.txt`.

```php
Swisseph::positions()->stars('Capella')->get();   // raw catalog name
Swisseph::positions()->asteroids(1862)->get();    // raw MPC number (Apollo)
```

---

## House (string)

Namespace: `DivineaLabs\Swisseph\Enums\House`  
Purpose: names of the twelve cusps and eight points of the Swiss Ephemeris house numbering (1–20), with
`getName()`, `cuspNumber()` (1–12, null for a point), `slug()` and `House::fromName()`. 1.0 house results are
`HouseCusps` (cusps by number, `Angles` by name); this enum names them.

| Case | Value | Name (`getName()`) |
|---|---:|---|
| HOUSE_1 | `1` | House 1 |
| HOUSE_2 | `2` | House 2 |
| HOUSE_3 | `3` | House 3 |
| HOUSE_4 | `4` | House 4 |
| HOUSE_5 | `5` | House 5 |
| HOUSE_6 | `6` | House 6 |
| HOUSE_7 | `7` | House 7 |
| HOUSE_8 | `8` | House 8 |
| HOUSE_9 | `9` | House 9 |
| HOUSE_10 | `10` | House 10 |
| HOUSE_11 | `11` | House 11 |
| HOUSE_12 | `12` | House 12 |
| ASCENDANT | `13` | Ascendant |
| MC | `14` | Midheaven |
| ARMC | `15` | ARMC |
| VERTEX | `16` | Vertex |
| EQUAT_ASC | `17` | Equatorial Ascendant |
| CO_ASC_KOCH | `18` | CO-Ascendant (W. Koch) |
| CO_ASC_MUNKASEY | `19` | CO-Ascendant (M. Munkasey) |
| POLAR_ASC_MUNKASEY | `20` | Polar Ascendant (M. Munkasey) |

---

## HouseSystems (string)

Namespace: `DivineaLabs\Swisseph\Enums\HouseSystems`  
Purpose: house system for `houses()`, `Swisseph::housePosition()` and `SWISSEPH_HOUSESYSTEM` (the one-letter
library code)

| Case | Value |
|---|---:|
| EQUAL | `A` |
| ALCABITIUS | `B` |
| CAMPANUS | `C` |
| EQUAL_MC | `D` |
| EQUAL_A | `E` |
| CARTER_POLI_EQUATORIAL | `F` |
| GAUQUELIN_36_SECTORS | `G` |
| HORIZON | `H` |
| SUNSHINE | `I` |
| SUNSHINE_ALTERNATIVE | `i` |
| KOCH | `K` |
| PULLEN_S_DELTA | `L` |
| MORINUS | `M` |
| WHOLE_SIGN | `N` |
| PORPHYRY | `O` |
| PLACIDUS | `P` |
| PULLEN_S_RATIO | `Q` |
| REGIOMONTANUS | `R` |
| SRIPATI | `S` |
| POLICH_PAGE | `T` |
| KRUSINSKI_PISA_GOELZER | `U` |
| EQUAL_VEHLOW | `V` |
| EQUAL_WHOLE_SIGN | `W` |
| AXIAL_ROTATION_SYSTEM_MERIDIAN | `X` |
| APC_HOUSES | `Y` |

Note:
- `WHOLE_SIGN (N)` is explicitly noted as “Aries = 1st House” in code.

---

## ObserverPosition (string)

Namespace: `DivineaLabs\Swisseph\Enums\ObserverPosition`  
Purpose: where positions are seen from (`PositionsBuilder::observer()`)

| Case | Value |
|---|---|
| GEOCENTRIC | `geo` (default) |
| HELIOCENTRIC | `hel` |
| BARYCENTRIC | `bary` |
| TOPOCENTRIC | `topo` |
| PLANETOCENTRIC | `pc` (needs the centre body) |

TOPOCENTRIC needs `location()`.

---

## PlanetBody (int)

Namespace: `DivineaLabs\Swisseph\Enums\PlanetBody`  
Purpose: Planet/body identifiers (Swiss Ephemeris body numbers), with `getName()`, `slug()` and
`PlanetBody::fromName()`. The body key in `AstroTimeFrame::$bodies` is the lowercase case name (`mean_node`).

| Case | Value | Name (`getName()`) |
|---|---:|---|
| ECL_NUT | -1 | Ecliptic / Nutation |
| SUN | 0 | Sun |
| MOON | 1 | Moon |
| MERCURY | 2 | Mercury |
| VENUS | 3 | Venus |
| MARS | 4 | Mars |
| JUPITER | 5 | Jupiter |
| SATURN | 6 | Saturn |
| URANUS | 7 | Uranus |
| NEPTUNE | 8 | Neptune |
| PLUTO | 9 | Pluto |
| MEAN_NODE | 10 | Mean Node |
| TRUE_NODE | 11 | True Node |
| MEAN_APOG | 12 | Mean Apogee (Lilith) |
| OSCU_APOG | 13 | Osculating Apogee |
| EARTH | 14 | Earth |
| CHIRON | 15 | Chiron |
| PHOLUS | 16 | Pholus |
| CERES | 17 | Ceres |
| PALLAS | 18 | Pallas |
| JUNO | 19 | Juno |
| VESTA | 20 | Vesta |
| INTP_APOG | 21 | Interpolated Apogee |
| INTP_PERG | 22 | Interpolated Perigee |
| NPLANETS | 23 | Planet count |
| CUPIDO | 40 | Cupido |
| HADES | 41 | Hades |
| ZEUS | 42 | Zeus |
| KRONOS | 43 | Kronos |
| APOLLON | 44 | Apollon |
| ADMETOS | 45 | Admetos |
| VULKANUS | 46 | Vulkanus |
| POSEIDON | 47 | Poseidon |
| ISIS | 48 | Isis |
| NIBIRU | 49 | Nibiru |
| HARRINGTON | 50 | Harrington |
| NEPTUNE_LEVERRIER | 51 | Neptune (Leverrier) |
| NEPTUNE_ADAMS | 52 | Neptune (Adams) |
| PLUTO_LOWELL | 53 | Pluto (Lowell) |
| PLUTO_PICKERING | 54 | Pluto (Pickering) |
| VULCAN | 55 | Vulcan |
| SELENA | 56 | Selena / White Moon |
| PROSERPINA | 57 | Proserpina |
| WALDEMATH | 58 | Waldemath |

### Additional information (from `getAdditionalInformation()`)

Only provided for the following bodies (null for every other one):

- HARRINGTON:
  This is another attempt to predict Planet X's orbit and position from perturbations in the orbits of Uranus and Neptune.
  It was published in The Astronomical Journal 96(4), October 1988, p. 1476ff. Its precision is meant to be of the order of
  +/- 30 degrees. According to Harrington there is also the possibility that it is actually located in the opposite
  constellation, i.e. Taurus instead of Scorpio. The planet has a mean solar distance of about 100 AU and a period of about
  1000 years.

- NIBIRU:
  A highly speculative planet derived from the theory of Zecharia Sitchin, who is an expert in ancient Mesopotamian history
  and a "paleoastronomer". The elements have been supplied by Christian Woeltge, Hannover. This planet is interesting
  because of its bizarre orbit. It moves in clockwise direction and has a period of 3600 years. Its orbit is extremely eccentric.
  It has its perihelion within the asteroid belt, whereas its aphelion lies at about 12 times the mean distance of Pluto. In
  spite of its retrograde motion, it seems to move counterclockwise in recent centuries. The reason is that it is so slow that
  it does not even compensate the precession of the equinoxes.

- VULCAN:
  This is a ‘hypothetical’ planet inside the orbit of Mercury (not identical to the "Uranian" planet Vulkanus). Orbital elements
  according to L.H. Weston. Note that the speed of this “planet” does not agree with the Kepler laws. It is too fast by 10
  degrees per year.

- WALDEMATH:
  This is another hypothetical second Moon of the Earth, postulated by a Dr. Waldemath in the Monthly Wheather Review
  1/1898. Its distance from the Earth is 2.67 times the distance of the Moon, its daily motion about 3 degrees. The orbital
  elements have been derived from Waldemath’s original data. There are significant differences from elements used in
  earlier versions of Solar Fire, due to different interpretations of the values given by Waldemath. After a discussion
  between Graham Dawson and Dieter Koch it has been agreed that the new solution is more likely to be correct. The new
  ephemeris does not agree with Delphine Jay’s ephemeris either, which is obviously inconsistent with Waldemath’s data.
  This body has never been confirmed. With its 700-km diameter and an apparent diameter of 2.5 arc min, this should
  have been possible very soon after Waldemath’s publication.

---

## Sidereal (int)

Namespace: `DivineaLabs\Swisseph\Enums\Sidereal`  
Purpose: Sidereal ayanamsha (`SE_SIDM_*` constants) for `sidereal()` and crossings

| Case | Value |
|---|---:|
| FAGAN_BRADLEY | 0 |
| LAHIRI | 1 |
| DE_LUCE | 2 |
| RAMAN | 3 |
| SUSHA_SHASI | 4 |
| KRISHNAMURTI | 5 |
| DJWHAL_KHUL | 6 |
| YUKTESHWAR | 7 |
| BHASIN | 8 |
| BABYLONIAN_KUGLER_1 | 9 |
| BABYLONIAN_KUGLER_2 | 10 |
| BABYLONIAN_KUGLER_3 | 11 |
| BABYLONIAN_HUBER | 12 |
| BABYLONIAN_ETA | 13 |
| BABYLONIAN_ALDEBARAN | 14 |
| HIPPARCHOS | 15 |
| SASSANIAN | 16 |
| GALATIC_CENTER | 17 |
| J200 | 18 |
| J1900 | 19 |
| B1950 | 20 |
| SURYASIDDHANTA | 21 |
| SURYASIDDHANTA_MEAN_SUN | 22 |
| ARYABHATA | 23 |
| ARYABHATA_MEAN_SUN | 24 |
| SS_REVATI | 25 |
| SS_CITRA | 26 |
| TRUE_CITRA | 27 |
| TRUE_REVATI | 28 |
| TRUE_PUSHYA | 29 |
| GALATIC_GIL_BRAND | 30 |
| GALACTIC_EQUATOR_1958 | 31 |
| GALACTIC_EQUATOR | 32 |
| GALATIC_MID_MULA | 33 |
| SKYDRAM | 34 |
| TRUE_MULA | 35 |
| DHRUVA | 36 |
| ARYABHATA_522 | 37 |
| BABYLONIAN_BRITTON | 38 |
| VEDIC_SHEORAN | 39 |
| COCHRANE | 40 |
| GALACTIC_EQUATOR_FIORENZA | 41 |
| VETTIUS_VALENS | 42 |
| LAHIRI_1940 | 43 |
| LAHIRI_VP285 | 44 |
| KRISHNAMURTI_VP291 | 45 |
| LAHIRI_ICRC | 46 |

---

## Section (string)

Namespace: `DivineaLabs\Swisseph\Enums\Section`
Purpose: what `PositionsBuilder::with()` computes beyond the ecliptic position.

| Case | Value | Fills `BodyPosition::` | Needs |
|---|---|---|---|
| ECLIPTIC | `ecliptic` | `$ecliptic` (always computed) | |
| EQUATORIAL | `equatorial` | `$equatorial` | |
| HORIZONTAL | `horizontal` | `$horizontal` | `location()` |
| CARTESIAN | `cartesian` | `$cartesian` | |
| HOUSE_POSITION | `house_position` | `$housePosition` | `location()`, `houses()`; geocentric or topocentric observer |
| PHENOMENA | `phenomena` | `$phenomena` | not for fixed stars or a planetocentric observer |
| NODES | `nodes` | `$nodes` (null for bodies without nodes) | not for a planetocentric observer |
| GAUQUELIN | `gauquelin` | `$gauquelinSector` | `location()`; geocentric or topocentric observer |

---

## Relation (string)

Namespace: `DivineaLabs\Swisseph\Enums\Relation`
Purpose: `PositionsBuilder::relativeTo($body, $relation)`, applied to the ecliptic and equatorial sections.

| Case | Value |
|---|---|
| DIFFERENCE | `difference` |
| MIDPOINT | `midpoint` |

---

## NodesMethod (int)

Namespace: `DivineaLabs\Swisseph\Enums\NodesMethod`
Purpose: `PositionsBuilder::nodesMethod()` for `Section::NODES` (`SE_NODBIT_*`).

| Case | Value | Meaning |
|---|---:|---|
| MEAN | 1 | Mean nodes and apsides (default) |
| OSCULATING | 2 | Osculating |
| OSCULATING_BARYCENTRIC | 4 | Osculating, relative to the solar system barycentre |

---

## GauquelinMethod (int)

Namespace: `DivineaLabs\Swisseph\Enums\GauquelinMethod`
Purpose: `PositionsBuilder::gauquelinMethod()` for `Section::GAUQUELIN` (`swe_gauquelin_sector` method).

| Case | Value | Meaning |
|---|---:|---|
| WITH_LATITUDE | 0 | Geometric, with the body's ecliptic latitude (default) |
| WITHOUT_LATITUDE | 1 | Geometric, latitude 0 |
| RISE_SET_DISC_CENTER | 2 | From rise and set of the disc centre |
| RISE_SET_DISC_CENTER_REFRACTED | 3 | Same, with refraction |
| RISE_SET_UPPER_LIMB | 4 | From rise and set of the upper limb |
| RISE_SET_UPPER_LIMB_REFRACTED | 5 | Same, with refraction |

Methods 2–5 give a null sector for a circumpolar body. The refracted methods use the request's `atmosphere()`, else
1013.25 hPa and 15 °C.

---

## EphemerisKind (string)

Namespace: `DivineaLabs\Swisseph\Enums\EphemerisKind`
Purpose: `CalculationOptions::$ephemeris`, `SWISSEPH_EPHEMERIS`, and `FrameContext::$ephemeris` (the ephemeris
actually used).

| Case | Value |
|---|---|
| SWISS | `swiss` |
| JPL | `jpl` |
| MOSHIER | `moshier` |

---

## BodyKind (string)

Namespace: `DivineaLabs\Swisseph\Enums\BodyKind`
Purpose: `BodyRef::$kind`.

| Case | Value |
|---|---|
| PLANET | `planet` |
| FIXED_STAR | `fixed_star` |
| ASTEROID | `asteroid` |
| MOON | `moon` (planetary moon) |
| FICTITIOUS | `fictitious` |

---

## ZodiacSign (string)

Namespace: `DivineaLabs\Swisseph\Enums\ZodiacSign`
Purpose: `EclipticCoordinates::sign()`; `ZodiacSign::fromLongitude(float)`.

Cases `ARIES` … `PISCES`, values the lowercase names (`aries` … `pisces`).

---

## Event enums

| Enum | Cases (value) |
|---|---|
| `DiscMode` | BOTTOM (`discbottom`, default), CENTER (`disccenter`), HINDU (`hindu`) |
| `RiseSetEventType` | RISE (`rise`), SET (`set`) |
| `EclipseKind` | SOLAR (`solar`), LUNAR (`lunar`) |
| `EclipseScope` | GLOBAL (`global`), LOCAL (`local`) |
| `EclipseType` | TOTAL, ANNULAR, PARTIAL, HYBRID, PENUMBRAL (lowercase values) |
| `Centrality` | CENTRAL (`central`), NON_CENTRAL (`non-central`) |
| `OccultationScope` | GLOBAL (`global`), LOCAL (`local`) |
| `OccultationType` | TOTAL, ANNULAR, PARTIAL, HYBRID (lowercase values) |
| `OccultationVisibility` | DAYTIME (`daytime`: entirely by daylight), SUNSET (`sunset`: begins by daylight), SUNRISE (`sunrise`: ends by daylight) |
| `HeliacalEventType` | HELIACAL_RISING, HELIACAL_SETTING, MORNING_LAST, EVENING_FIRST (lowercase values) |
