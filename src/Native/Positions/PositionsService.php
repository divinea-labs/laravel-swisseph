<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native\Positions;

use Carbon\Carbon;
use Closure;
use DivineaLabs\Swisseph\Data\AstroTimeFrame;
use DivineaLabs\Swisseph\Data\Frame\Angles;
use DivineaLabs\Swisseph\Data\Frame\BodyPosition;
use DivineaLabs\Swisseph\Data\Frame\BodyRef;
use DivineaLabs\Swisseph\Data\Frame\EclipticCoordinates;
use DivineaLabs\Swisseph\Data\Frame\FrameContext;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Data\Frame\HouseCusps;
use DivineaLabs\Swisseph\Data\Frame\Obliquity;
use DivineaLabs\Swisseph\Enums\BodyKind;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\Section;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\HouseCalls;
use DivineaLabs\Swisseph\Native\HousePositionFailedException;
use DivineaLabs\Swisseph\Native\HousePositionService;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\SwissEph;
use DivineaLabs\Swisseph\Support\Calendar;
use DivineaLabs\Swisseph\Support\Ffi\Deadline;
use DivineaLabs\Swisseph\Support\Ffi\ReportsEphemerisFallback;
use Generator;
use InvalidArgumentException;

/**
 * Positions straight from the library into AstroTimeFrame: one frame, or a series of frames at
 * a fixed step.
 *
 * Each frame is one synchronous block: set the library state the request needs (ephe path, JPL
 * file, sidereal mode, topocentric position), compute, copy into Data. Nothing request-specific
 * is kept between calls, so one instance serves every request of a long-lived worker; frames()
 * sets the state again for every frame, because the caller may use the library between two.
 *
 * Bodies are computed with SEFLG_SPEED always. An ephemeris fallback (a missing .se1 file, the
 * library then uses Moshier) is recorded in FrameContext::$ephemeris and reported through the
 * swisseph.on_ephemeris_fallback policy once per call: after the frame, or at the first frame of
 * a series that has it.
 *
 * @internal
 */
final class PositionsService
{
    use ReportsEphemerisFallback;

    public function __construct(private readonly Library $library) {}

    public function frame(PositionsRequest $request): AstroTimeFrame
    {
        $this->guard($request);
        $fallback = null;
        $frame = $this->compute($request, Calendar::julianDay($request->at), $request->at->copy()->utc(), $fallback);
        if ($fallback !== null) {
            $this->reportFallback($fallback);
        }

        return $frame;
    }

    /**
     * $count frames from $request->at, $stepDays apart (negative steps go back in time).
     * swisseph.timeout is checked before each frame and counts the calculation only, not the
     * consumer's time between two frames. A fallback is reported once, at the first frame that
     * has it (before that frame is handed out), so a consumer that stops early still sees it.
     *
     * @return Generator<int, AstroTimeFrame>
     */
    public function frames(PositionsRequest $request, int $count, float $stepDays): Generator
    {
        $this->guard($request); // here, not on the first iteration

        return $this->generate($request, $count, $stepDays);
    }

    /** @return Generator<int, AstroTimeFrame> */
    private function generate(PositionsRequest $request, int $count, float $stepDays): Generator
    {
        $deadline = Deadline::fromConfig();
        $start = $request->at->copy()->utc();
        $jd0 = Calendar::julianDay($start);
        $fallback = null;
        $reported = false;

        for ($i = 0; $i < $count; $i++) {
            $deadline?->check();
            $jdUt = $jd0 + $i * $stepDays;
            // Carbon arithmetic, not the Julian day: a JD double resolves ~20 µs, so a date read
            // back from it can fall a second short (03:04:04.99998 for 03:04:05)
            $at = self::frameTime($start, (int) round($i * $stepDays * 86_400_000_000));

            $frame = $this->compute($request, $jdUt, $at, $fallback);
            if ($fallback !== null && ! $reported) {
                $reported = true;
                $this->reportFallback($fallback);
            }

            $deadline?->pause();
            yield $i => $frame;
            $deadline?->resume();
        }
    }

    /**
     * $start moved by $microseconds. After the epoch it is built from the timestamp, which costs
     * half of Carbon's addMicroseconds() and matters in a 365-frame series; before it, the
     * "U.u" format reads fractions differently, so the slow exact way; the slow way too should
     * the format ever fail to parse.
     */
    private static function frameTime(Carbon $start, int $microseconds): Carbon
    {
        $total = (int) $start->format('u') + $microseconds;
        $seconds = $start->getTimestamp() + intdiv($total, 1_000_000);
        $fast = $total >= 0 && $seconds >= 0
            ? Carbon::createFromFormat('U.u', sprintf('%d.%06d', $seconds, $total % 1_000_000))
            : null;

        return $fast instanceof Carbon
            ? $fast->setTimezone($start->getTimezone())
            : $start->copy()->addMicroseconds($microseconds);
    }

    /** @param ?string $fallback set to the library's message of the first ephemeris fallback */
    private function compute(PositionsRequest $r, float $jdUt, Carbon $at, ?string &$fallback): AstroTimeFrame
    {
        $swe = $this->library->swe($r->options->ephemeris); // applies the configured ephe path, and the JPL file for JPL
        $flags = $this->flags($r);
        $this->applyState($swe, $r);

        $deltaTDays = $swe->deltatEx($jdUt, $flags);
        $eclNut = HouseCalls::eclipticNutation($swe, $jdUt, $flags);

        $houses = $r->houses !== null && $r->location !== null
            ? $this->houses($swe, $r->houses, $r->location, $jdUt, $flags)
            : null;
        $housePosition = $houses !== null && $r->location !== null && in_array(Section::HOUSE_POSITION, $r->sections, true)
            // tropical of date with the true obliquity (the mean one without nutation, already in $eclNut[0])
            ? HousePositionService::resolver($swe, $houses->used, $r->location, $jdUt, $flags & ~BodyCalculator::NOT_OF_DATE, $eclNut[0])
            : null;

        $calculator = new BodyCalculator($swe, $r, $jdUt, $jdUt + $deltaTDays, $flags);
        $bodies = [];
        foreach ($r->bodies as $body) {
            $bodies[$body->key()] = $this->bodyPosition($calculator, $r, $body, $calculator->ecliptic($body), $housePosition);
        }
        $used = $calculator->fallback()['ephemeris'] ?? null;
        $fallback ??= $calculator->fallback()['message'] ?? null;

        $ayanamsha = ($flags & C::SEFLG_SIDEREAL) !== 0 ? $swe->ayanamsaExUt($jdUt, $flags) : null;
        $siderealTime = $r->location !== null
            ? self::hours($swe->sidtime($jdUt) + $r->location->longitude / 15.0)
            : null;
        $equationOfTime = $swe->timeEqu($jdUt) * 86400.0;

        return new AstroTimeFrame(
            at: $at,
            julianDayUt: $jdUt,
            julianDayEt: $jdUt + $deltaTDays,
            deltaT: $deltaTDays * 86400.0,
            location: $r->location,
            context: new FrameContext(
                observer: $r->observer,
                center: $r->center,
                sidereal: $r->sidereal,
                ayanamsha: $ayanamsha,
                flags: $flags,
                ephemeris: $used !== null ? CalculationOptions::ephemerisOf($used) : $r->options->ephemeris,
            ),
            obliquity: new Obliquity(true: $eclNut[0], mean: $eclNut[1], nutationLongitude: $eclNut[2], nutationObliquity: $eclNut[3]),
            siderealTime: $siderealTime,
            equationOfTime: $equationOfTime,
            bodies: $bodies,
            houses: $houses,
        );
    }

    /**
     * The house position of one body, or null when the house system cannot place it (Koch for a
     * body off the ecliptic it treats as circumpolar, Placidus near the polar circles): one body
     * the system cannot place does not fail the frame.
     *
     * @param  Closure(float, float): float  $housePosition
     * @param  array{0: float, 1: float}  $point  tropical ecliptic longitude and latitude of date
     */
    private static function housePositionOrNull(Closure $housePosition, array $point): ?float
    {
        try {
            return $housePosition(...$point);
        } catch (HousePositionFailedException) {
            return null;
        }
    }

    /**
     * @param  array{xx: list<float>, related: list<float>}  $ecliptic  from BodyCalculator::ecliptic()
     * @param  ?Closure(float, float): float  $housePosition
     */
    private function bodyPosition(BodyCalculator $calculator, PositionsRequest $r, BodyRef $body, array $ecliptic, ?Closure $housePosition): BodyPosition
    {
        [$lon, $lat, $dist, $lonSpeed, $latSpeed, $distSpeed] = $ecliptic['related'];

        return new BodyPosition(
            $body,
            new EclipticCoordinates($lon, $lat, $dist, $lonSpeed, $latSpeed, $distSpeed),
            equatorial: in_array(Section::EQUATORIAL, $r->sections, true) ? $calculator->equatorial($body) : null,
            horizontal: $r->location !== null && in_array(Section::HORIZONTAL, $r->sections, true)
                ? $calculator->horizontal($body, $r->location)
                : null,
            cartesian: in_array(Section::CARTESIAN, $r->sections, true) ? $calculator->cartesian($body) : null,
            housePosition: $housePosition !== null ? self::housePositionOrNull($housePosition, $calculator->tropicalOfDate($body, $ecliptic)) : null,
            phenomena: in_array(Section::PHENOMENA, $r->sections, true) ? $calculator->phenomena($body) : null,
            nodes: in_array(Section::NODES, $r->sections, true) ? $calculator->nodes($body) : null,
            gauquelinSector: $r->location !== null && in_array(Section::GAUQUELIN, $r->sections, true)
                ? $calculator->gauquelinSector($body, $r->location)
                : null,
        );
    }

    /** Cusps and angles of the system actually used (Porphyry when the requested one fails: HouseCalls::houses()). */
    private function houses(SwissEph $swe, HouseSystems $requested, GeoPosition $at, float $jdUt, int $flags): HouseCusps
    {
        $h = HouseCalls::houses($swe, $jdUt, $flags, $at, $requested);
        [$asc, $mc, $armc, $vertex, $equatorialAsc, $koch, $munkasey, $polar] = array_slice($h['ascmc'], 0, 8);

        return new HouseCusps(
            requested: $requested,
            used: $h['used'],
            cusps: $h['cusps'],
            cuspSpeeds: $h['cuspSpeeds'],
            angles: new Angles($asc, $mc, $armc, $vertex, $equatorialAsc, $koch, $munkasey, $polar, array_slice($h['ascmcSpeeds'], 0, 8)),
        );
    }

    /**
     * The library state of a fresh process plus what the request sets; nothing from an earlier
     * request survives.
     */
    private function applyState(SwissEph $swe, PositionsRequest $r): void
    {
        if ($r->ayanT0 !== null && $r->ayan0 !== null) {
            $swe->setSidMode(C::SE_SIDM_USER | C::SE_SIDBIT_USER_UT, $r->ayanT0, $r->ayan0);
        } else {
            $swe->setSidMode($r->sidereal->value ?? C::SE_SIDM_FAGAN_BRADLEY); // the library default
        }
        $swe->setTopo($r->location->longitude ?? 0.0, $r->location->latitude ?? 0.0, $r->location->elevation ?? 0.0);
    }

    private function flags(PositionsRequest $r): int
    {
        $flags = $r->options->flags() | C::SEFLG_SPEED;
        $flags |= match ($r->observer) {
            ObserverPosition::TOPOCENTRIC => C::SEFLG_TOPOCTR,
            ObserverPosition::HELIOCENTRIC => C::SEFLG_HELCTR,
            ObserverPosition::BARYCENTRIC => C::SEFLG_BARYCTR,
            ObserverPosition::GEOCENTRIC, ObserverPosition::PLANETOCENTRIC => 0,
        };

        return $r->sidereal !== null || $r->ayanT0 !== null ? $flags | C::SEFLG_SIDEREAL : $flags;
    }

    private function guard(PositionsRequest $r): void
    {
        if ($r->observer === ObserverPosition::TOPOCENTRIC && $r->location === null) {
            throw new InvalidArgumentException('Topocentric positions need a location.');
        }
        if ($r->houses !== null && $r->location === null) {
            throw new InvalidArgumentException('Houses need a location.');
        }
        if ($r->houses === null && in_array(Section::HOUSE_POSITION, $r->sections, true)) {
            throw new InvalidArgumentException('House positions need a house system.');
        }
        if ($r->location === null && in_array(Section::HORIZONTAL, $r->sections, true)) {
            throw new InvalidArgumentException('Horizontal coordinates need a location.');
        }
        if ($r->location === null && in_array(Section::GAUQUELIN, $r->sections, true)) {
            throw new InvalidArgumentException('Gauquelin sectors need a location.');
        }
        // the library has no planetocentric phenomena, nodes or apsides (swetest leaves them out or
        // computes them geocentric); a Gauquelin sector and a house are places in the sky of an
        // observer on the Earth
        $offEarth = [ObserverPosition::HELIOCENTRIC, ObserverPosition::BARYCENTRIC, ObserverPosition::PLANETOCENTRIC];
        self::guardObserver($r, Section::PHENOMENA, 'Phenomena', [ObserverPosition::PLANETOCENTRIC]);
        self::guardObserver($r, Section::NODES, 'Nodes and apsides', [ObserverPosition::PLANETOCENTRIC]);
        self::guardObserver($r, Section::GAUQUELIN, 'Gauquelin sectors', $offEarth);
        self::guardObserver($r, Section::HOUSE_POSITION, 'House positions', $offEarth);
        // fixed stars have no phenomena; bodies without nodes and apsides get null (BodyCalculator::nodes())
        if (in_array(Section::PHENOMENA, $r->sections, true)) {
            $stars = array_map(static fn (BodyRef $b): string => $b->name, array_values(array_filter($r->bodies, static fn (BodyRef $b): bool => $b->kind === BodyKind::FIXED_STAR)));
            if ($stars !== []) {
                throw new InvalidArgumentException('Phenomena are not available for '.implode(', ', $stars).': the library computes none for fixed stars; select other bodies.');
            }
        }
        if ($r->observer === ObserverPosition::PLANETOCENTRIC && $r->center === null) {
            throw new InvalidArgumentException('Planetocentric positions need a centre body.');
        }
        if (($r->ayanT0 === null) !== ($r->ayan0 === null)) {
            throw new InvalidArgumentException('A custom ayanamsha needs both its reference date and its value there.');
        }
        if ($r->ayanT0 !== null && $r->sidereal !== null) {
            throw new InvalidArgumentException('Give either a sidereal mode or a custom ayanamsha, not both.');
        }
    }

    /** @param list<ObserverPosition> $observers the observers $section is not available for */
    private static function guardObserver(PositionsRequest $r, Section $section, string $what, array $observers): void
    {
        if (in_array($section, $r->sections, true) && in_array($r->observer, $observers, true)) {
            $observer = strtolower($r->observer->name);
            throw new InvalidArgumentException("{$what} are not available for a {$observer} observer.");
        }
    }

    /** Hours normalised to [0, 24). */
    private static function hours(float $hours): float
    {
        $h = fmod($hours, 24.0);
        if ($h < 0.0) {
            $h += 24.0;
        }

        return $h >= 24.0 ? 0.0 : $h;
    }
}
