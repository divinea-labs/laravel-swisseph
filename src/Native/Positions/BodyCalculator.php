<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native\Positions;

use DivineaLabs\Swisseph\Data\Frame\BodyRef;
use DivineaLabs\Swisseph\Data\Frame\CartesianCoordinates;
use DivineaLabs\Swisseph\Data\Frame\EclipticCoordinates;
use DivineaLabs\Swisseph\Data\Frame\EquatorialCoordinates;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Data\Frame\HorizontalCoordinates;
use DivineaLabs\Swisseph\Data\Frame\NodesApsides;
use DivineaLabs\Swisseph\Data\Frame\Phenomena;
use DivineaLabs\Swisseph\Enums\BodyKind;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\Degrees;
use DivineaLabs\Swisseph\Native\EphemerisCheck;
use DivineaLabs\Swisseph\Native\SwissEph;
use DivineaLabs\Swisseph\Native\SwissEphException;

/**
 * The coordinates of bodies in one frame, as swetest computes its columns: one library call per
 * body and coordinate system, with the frame's flags (observer, sidereal, calculation options).
 *
 * Planetocentric positions come from swe_calc_pctr (ephemeris time); fixed stars, which have no
 * planetocentric position, stay geocentric, as in swetest. A relation (-d / -D) replaces the
 * ecliptic and equatorial coordinates by the difference to, or the midpoint with, the reference
 * body computed the same way; the reference is computed once per coordinate system. The
 * reference is always a planet, so under a planetocentric observer it is seen from the centre
 * body (swetest -pc computes it geocentric), while a related fixed star is seen from the Earth.
 *
 * Phenomena, nodes and apsides and Gauquelin sectors come from their own library calls with the
 * frame's flags, as swetest calls them. The first call whose return flags show another ephemeris
 * than the requested one (a missing .se1 file) is kept for fallback(); swe_nod_aps and
 * swe_gauquelin_sector return no flags, the body's own position call reports their files.
 *
 * Lives for one frame only: the library state must not change while it is used.
 *
 * @internal
 */
final class BodyCalculator
{
    /** Standard atmosphere for refraction: hPa, °C. */
    public const PRESSURE = 1013.25;

    public const TEMPERATURE = 15.0;

    /** @var array<int, list<float>> reference body coordinates by flags */
    private array $reference = [];

    /** @var ?array{ephemeris: int, message: string} */
    private ?array $fallback = null;

    /** Whether a body computed so far needs the Moon file checked; null once it is (fallback(), or a geocentric Moon call). */
    private ?bool $needsMoon = false;

    /** Mean lunar points: the library computes them from formulae, with no Moon file. */
    private const ANALYTIC = [C::SE_MEAN_NODE, C::SE_MEAN_APOG, C::SE_INTP_APOG, C::SE_INTP_PERG];

    public function __construct(
        private readonly SwissEph $swe,
        private readonly PositionsRequest $request,
        private readonly float $jdUt,
        private readonly float $jdEt,
        private readonly int $flags,
    ) {}

    /**
     * Ecliptic coordinates: the body's own (xx, with the call's return flags and warning) and
     * related to the reference body when the request has a relation (related, else xx again).
     *
     * @return array{xx: list<float>, related: list<float>, flags: int, warning: ?string}
     */
    public function ecliptic(BodyRef $body): array
    {
        $result = $this->calc($body, $this->flags);

        return [...$result, 'related' => $this->relate($result['xx'], $this->flags)];
    }

    /** The bits that move a position off the tropical ecliptic of date. */
    public const NOT_OF_DATE = C::SEFLG_SIDEREAL | C::SEFLG_J2000 | C::SEFLG_ICRS;

    /**
     * The body's tropical ecliptic longitude and latitude of date, which swe_house_pos() needs
     * (a house is a division of the observer's sky, the same for every zodiac): $ecliptic['xx']
     * when the frame is tropical of date already, else one more call without the sidereal,
     * J2000 and ICRS bits. Geocentric or topocentric only: PositionsService rejects house
     * positions for other observers.
     *
     * @param  array{xx: list<float>}  $ecliptic  from ecliptic()
     * @return array{0: float, 1: float}
     */
    public function tropicalOfDate(BodyRef $body, array $ecliptic): array
    {
        $flags = $this->flags & ~self::NOT_OF_DATE;
        $xx = $flags === $this->flags ? $ecliptic['xx'] : $this->geocentric($body, $flags)['xx'];

        return [$xx[0], $xx[1]];
    }

    public function equatorial(BodyRef $body): EquatorialCoordinates
    {
        $flags = $this->flags | C::SEFLG_EQUATORIAL;
        [$ra, $decl, $dist, $raSpeed, $declSpeed, $distSpeed] = $this->relate($this->calc($body, $flags)['xx'], $flags);

        return new EquatorialCoordinates($ra, $decl, $dist, $raSpeed, $declSpeed, $distSpeed);
    }

    /** Rectangular coordinates in AU and AU/day on the ecliptic and the equator; not related. */
    public function cartesian(BodyRef $body): CartesianCoordinates
    {
        $keys = ['x', 'y', 'z', 'dx', 'dy', 'dz'];

        return new CartesianCoordinates(
            ecliptic: array_combine($keys, $this->calc($body, $this->flags | C::SEFLG_XYZ)['xx']),
            equatorial: array_combine($keys, $this->calc($body, $this->flags | C::SEFLG_XYZ | C::SEFLG_EQUATORIAL)['xx']),
        );
    }

    /**
     * Azimuth (from south, westward) and altitudes at $location, from the apparent topocentric
     * equatorial position of date whatever the observer and options of the request (as swetest);
     * not related.
     */
    public function horizontal(BodyRef $body, GeoPosition $location): HorizontalCoordinates
    {
        $flags = ($this->flags & SwissEph::EPHEMERIS_MASK) | C::SEFLG_EQUATORIAL | C::SEFLG_TOPOCTR;
        $xx = $this->geocentric($body, $flags)['xx'];
        $atmosphere = $this->request->atmosphere;
        $h = $this->swe->azalt(
            $this->jdUt,
            C::SE_EQU2HOR,
            [$location->longitude, $location->latitude, $location->elevation],
            $atmosphere['pressure'] ?? self::PRESSURE,
            $atmosphere['temperature'] ?? self::TEMPERATURE,
            $xx,
        );

        return new HorizontalCoordinates($h['azimuth'], $h['trueAltitude'], $h['apparentAltitude']);
    }

    /**
     * swe_pheno_ut(): seen from the Earth's centre, or from the location when topocentric. The
     * library computes phenomena from the Earth only: under a heliocentric or barycentric
     * observer they stay geocentric (PositionsService rejects them for a planetocentric one).
     */
    public function phenomena(BodyRef $body): Phenomena
    {
        [$phaseAngle, $phase, $elongation, $diameter, $magnitude] = $this->noted(
            $this->swe->phenoUt($this->jdUt, self::libraryId($body), $this->flags),
        )['attr'];

        return new Phenomena($phaseAngle, $phase, $elongation, $diameter, $magnitude);
    }

    /**
     * swe_nod_aps_ut() with the request's NodesMethod; null for the bodies the library computes
     * none for (lunar nodes and apsides, fictitious bodies, planetary moons, fixed stars).
     */
    public function nodes(BodyRef $body): ?NodesApsides
    {
        if (! self::hasNodes($body)) {
            return null;
        }
        $n = $this->swe->nodApsUt($this->jdUt, self::libraryId($body), $this->flags, $this->request->nodesMethod->value);
        $point = static fn (array $x): EclipticCoordinates => new EclipticCoordinates(...$x);

        return new NodesApsides($point($n['ascending']), $point($n['descending']), $point($n['perihelion']), $point($n['aphelion']));
    }

    /** The flags that keep the Gauquelin sector astronomical: ephemeris, observer at the place, corrections. */
    private const GAUQUELIN_FLAGS = SwissEph::EPHEMERIS_MASK | C::SEFLG_TOPOCTR | C::SEFLG_TRUEPOS
        | C::SEFLG_NONUT | C::SEFLG_NOABERR | C::SEFLG_NOGDEFL;

    /**
     * swe_gauquelin_sector() at $location with the request's GauquelinMethod; the refracted
     * rise/set methods use the request's atmosphere, else the standard one (as HORIZONTAL).
     * Null when a rise/set method finds no rise or set (a circumpolar body): there is no sector.
     *
     * The sector is a place in the observer's sky, independent of zodiac and reference frame:
     * the library places the body (methods 0 and 1) against a tropical ARMC of date, so the
     * sidereal, J2000, ICRS and observer bits are left out (they would move the body).
     *
     * swe_gauquelin_sector() returns no flags, and its non-fatal warnings are dropped
     * (SwissEph::gauquelinSector()): an ephemeris fallback shows in the body's own position call.
     */
    public function gauquelinSector(BodyRef $body, GeoPosition $location): ?float
    {
        $star = $body->kind === BodyKind::FIXED_STAR ? (string) $body->id : '';
        $atmosphere = $this->request->atmosphere;

        return $this->swe->gauquelinSector(
            $this->jdUt,
            $star === '' ? self::libraryId($body) : 0,
            $star,
            $this->flags & self::GAUQUELIN_FLAGS,
            $this->request->gauquelinMethod->value,
            [$location->longitude, $location->latitude, $location->elevation],
            $atmosphere['pressure'] ?? self::PRESSURE,
            $atmosphere['temperature'] ?? self::TEMPERATURE,
        );
    }

    /**
     * The first ephemeris fallback among the calls made so far: the ephemeris flag the library
     * used and its message.
     *
     * @return ?array{ephemeris: int, message: string}
     */
    public function fallback(): ?array
    {
        if ($this->needsMoon === true && $this->fallback === null && ($this->flags & SwissEph::EPHEMERIS_MASK) !== C::SEFLG_MOSEPH) {
            $this->checkMoon();
        }
        $this->needsMoon = null;

        return $this->fallback;
    }

    /**
     * The Moon file, checked once per frame. A position call says so when the library takes the
     * Moon from Moshier (EphemerisCheck), but not always: a topocentric call clears that
     * warning (swe_deltat_ex() empties serr), and a body computed from an Earth the library
     * saved at the same date carries none. One geocentric swe_calc_ut() of the Moon after the
     * frame's calls does, also when it is answered from the library's cache (SwissEph keeps the
     * warning). Not needed when the frame computes the Moon geocentrically itself, nor for a
     * frame of mean lunar points only, which needs no Moon file.
     */
    private function checkMoon(): void
    {
        try {
            $this->noted($this->swe->calcUt($this->jdUt, C::SE_MOON, $this->flags & ~C::SEFLG_TOPOCTR));
        } catch (SwissEphException) {
            // as EphemerisCheck::probe(): the frame's own calls have run, a rejected probe tells nothing
        }
    }

    /**
     * Notes whether $body needs the Moon file checked, or (a Moon call without SEFLG_TOPOCTR in
     * $flags) checks it itself.
     */
    private function marks(BodyRef $body, int $flags): void
    {
        if ($body->kind !== BodyKind::PLANET) {
            $this->needsMoon = true;
        } elseif ($body->id === C::SE_MOON && ($flags & C::SEFLG_TOPOCTR) === 0) {
            $this->needsMoon = null;
        } elseif (! in_array($body->id, self::ANALYTIC, true)) {
            $this->needsMoon = true;
        }
    }

    /** @return array{xx: list<float>, flags: int, warning: ?string} */
    private function calc(BodyRef $body, int $flags): array
    {
        $center = $this->request->center;
        if ($this->request->observer === ObserverPosition::PLANETOCENTRIC && $center !== null && $body->kind !== BodyKind::FIXED_STAR) {
            if ($this->needsMoon === false) {
                $this->marks($body, C::SEFLG_TOPOCTR); // a planetocentric Moon does not check the file either
            }

            return $this->noted($this->swe->calcPctr($this->jdEt, self::libraryId($body), $center->value, $flags));
        }

        return $this->geocentric($body, $flags);
    }

    /** @return array{xx: list<float>, flags: int, warning: ?string} */
    private function geocentric(BodyRef $body, int $flags): array
    {
        if ($this->needsMoon !== null) {
            $this->marks($body, $flags);
        }
        if ($body->kind === BodyKind::FIXED_STAR) {
            $star = $this->swe->fixstar2Ut((string) $body->id, $this->jdUt, $flags);

            return $this->noted(['xx' => $star['xx'], 'flags' => $star['flags'], 'warning' => $star['warning']]);
        }

        return $this->noted($this->swe->calcUt($this->jdUt, self::libraryId($body), $flags));
    }

    /**
     * Keeps the first fallback: a call whose ephemeris differs from the requested one.
     *
     * @template T of array{flags: int, warning: ?string}
     *
     * @param  T  $result
     * @return T
     */
    private function noted(array $result): array
    {
        $message = $this->fallback === null ? EphemerisCheck::fallback($result, $this->flags) : null;
        if ($message !== null) {
            $this->fallback = ['ephemeris' => EphemerisCheck::used($result), 'message' => $message];
        }

        return $result;
    }

    /**
     * swetest -d: x − ref, the first coordinate as a signed arc in [-180, 180);
     * swetest -D: (x + ref) / 2, the first coordinate as the midpoint along the shorter arc.
     *
     * @param  list<float>  $xx
     * @return list<float>
     */
    private function relate(array $xx, int $flags): array
    {
        if ($this->request->relation === null) {
            return $xx;
        }
        [$reference, $relation] = $this->request->relation;
        $ref = $this->reference[$flags] ??= $this->calc($reference, $flags)['xx'];

        $out = [];
        foreach ($xx as $i => $x) {
            $out[] = $relation === 'difference' ? $x - $ref[$i] : ($x + $ref[$i]) / 2.0;
        }
        $arc = Degrees::signedArc($xx[0], $ref[0]);
        $out[0] = $relation === 'difference' ? $arc : Degrees::normalized($ref[0] + $arc / 2.0);

        return $out;
    }

    /**
     * Whether swe_nod_aps computes nodes and apsides of $body: the Sun (the Earth's orbit), the
     * Moon, the planets, Chiron to Vesta and the asteroids. Its own rule (swecl.c) rejects the
     * lunar nodes and apogees, fictitious bodies and planetary moons; the interpolated apsides
     * are lunar points too, and fixed stars have no orbit.
     */
    private static function hasNodes(BodyRef $body): bool
    {
        $lunarPoints = [C::SE_MEAN_NODE, C::SE_TRUE_NODE, C::SE_MEAN_APOG, C::SE_OSCU_APOG, C::SE_INTP_APOG, C::SE_INTP_PERG];

        return match ($body->kind) {
            BodyKind::ASTEROID => true,
            BodyKind::PLANET => $body->id >= 0 && $body->id < C::SE_NPLANETS && ! in_array($body->id, $lunarPoints, true),
            BodyKind::FIXED_STAR, BodyKind::MOON, BodyKind::FICTITIOUS => false,
        };
    }

    private static function libraryId(BodyRef $body): int
    {
        return $body->kind === BodyKind::ASTEROID ? C::SE_AST_OFFSET + (int) $body->id : (int) $body->id;
    }
}
