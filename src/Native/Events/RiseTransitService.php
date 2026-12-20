<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native\Events;

use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\DiscMode;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Exceptions\UnsupportedEventBodyException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\EphemerisCheck;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\SwissEph;
use DivineaLabs\Swisseph\Native\SwissEphException;
use DivineaLabs\Swisseph\Support\Ffi\Deadline;
use DivineaLabs\Swisseph\Support\Ffi\ReportsEphemerisFallback;
use InvalidArgumentException;

/**
 * Rises, settings and meridian transits straight from swe_rise_trans(), as Julian days (UT).
 *
 * The searches are those of swetest -rise / -metr (v2.10.04): the same steps between two
 * library calls, the same skip over days a circumpolar body cannot rise or set, so the times
 * agree with swetest's. A body is a PlanetBody or a fixed star name.
 *
 * Each call is one synchronous block: set the library state (ephe path, JPL file, topocentric
 * position), search, return plain values. Only the ephemeris of the CalculationOptions is used
 * (the library computes risings from apparent positions). swisseph.timeout is checked before
 * each search step; an ephemeris fallback is reported once per call, after the search.
 *
 * @internal
 */
final class RiseTransitService
{
    use ReportsEphemerisFallback;

    private const OK = 0;

    private const ERR = -1;

    public function __construct(private readonly Library $library) {}

    /** The swe_rise_trans() rsmi bits of a disc mode, without SE_CALC_RISE / SE_CALC_SET. */
    public static function riseFlags(DiscMode $disc, bool $refraction = true): int
    {
        $flags = match ($disc) {
            DiscMode::BOTTOM => C::SE_BIT_DISC_BOTTOM,
            DiscMode::CENTER => C::SE_BIT_DISC_CENTER,
            DiscMode::HINDU => C::SE_BIT_HINDU_RISING,
        };

        return $refraction ? $flags : $flags | C::SE_BIT_NO_REFRACTION;
    }

    /**
     * The next rise and the next setting after $jdUtStart, one step of swetest's -rise loop: a
     * rise after the setting found is dropped (the next step finds it), and a setting missing
     * after $jdUtStart is looked for again after the rise. Null when neither exists (the body
     * stays above or below the horizon).
     *
     * @param  int  $rsmi  riseFlags()
     * @param  float  $pressure  hPa (0: estimated from the elevation)
     * @param  float  $temperature  °C
     * @return ?array{rise: ?float, set: ?float}
     */
    public function riseSet(PlanetBody|string $body, float $jdUtStart, GeoPosition $at, int $rsmi, float $pressure, float $temperature, ?CalculationOptions $options = null): ?array
    {
        [$swe, $ipl, $star, $flags] = $this->prepare($body, $at, $options, 'rise and set times');
        $pair = $this->step($swe, $ipl, $star, $flags, $jdUtStart, $at, $rsmi, $pressure, $temperature);
        $this->reportFallbackOf($this->probe($swe, $ipl, $star, $flags, [$jdUtStart, $pair['rise'] ?? null, $pair['set'] ?? null]));

        return $pair;
    }

    /**
     * Every rise/set pair swetest -rise finds while its search start stays before $jdUtEnd
     * (swetest -n<days>: $jdUtEnd = $jdUtStart + days). Days without either are left out.
     * A pair may end after $jdUtEnd.
     *
     * @param  int  $rsmi  riseFlags()
     * @return list<array{rise: ?float, set: ?float}>
     */
    public function riseSets(PlanetBody|string $body, float $jdUtStart, float $jdUtEnd, GeoPosition $at, int $rsmi, float $pressure, float $temperature, ?CalculationOptions $options = null): array
    {
        [$swe, $ipl, $star, $flags] = $this->prepare($body, $at, $options, 'rise and set times');
        $deadline = Deadline::fromConfig();
        // swetest's step past an event: coarse where the fast method of the library applies
        $dayFraction = abs($at->latitude) < 60 && $star === '' && $ipl >= C::SE_SUN && $ipl <= C::SE_PLUTO ? 0.01 : 0.0001;

        $pairs = [];
        $fallback = $this->probe($swe, $ipl, $star, $flags, [$jdUtStart]);
        $t = $jdUtStart;
        $lastWasEmpty = false;
        while ($t < $jdUtEnd) {
            $deadline?->check();
            if ($lastWasEmpty && $star === '' && $this->staysCircumpolar($swe, $ipl, $flags, $t, $at)) {
                $t += 1;

                continue;
            }

            $pair = $this->step($swe, $ipl, $star, $flags, $t, $at, $rsmi, $pressure, $temperature);
            if ($pair === null) {
                $t += 1;
                $lastWasEmpty = true;

                continue;
            }

            $pairs[] = $pair;
            $fallback ??= $this->probe($swe, $ipl, $star, $flags, [$pair['rise'], $pair['set']]);
            $lastWasEmpty = false;
            $t = ($pair['set'] ?? $pair['rise']) + $dayFraction;
        }
        $this->reportFallbackOf($fallback);

        return $pairs;
    }

    /**
     * $count upper (culmination) and lower meridian transits from $jdUtStart, each upper transit
     * with the lower one after it. swetest -metr searches both from the same start and prints
     * "-" for an upper transit that comes after the lower one; that unpaired lower transit is
     * skipped here, so the result always has $count pairs.
     *
     * @return list<array{upper: float, lower: float}>
     */
    public function transits(PlanetBody|string $body, float $jdUtStart, GeoPosition $at, int $count, ?CalculationOptions $options = null): array
    {
        if ($count < 1) {
            throw new InvalidArgumentException("The number of meridian transits must be >= 1, got {$count}.");
        }
        [$swe, $ipl, $star, $flags] = $this->prepare($body, $at, $options, 'meridian transits');
        $deadline = Deadline::fromConfig();

        $transits = [];
        $fallback = $this->probe($swe, $ipl, $star, $flags, [$jdUtStart]);
        $t = $jdUtStart;
        while (count($transits) < $count) {
            $deadline?->check();
            $upper = $this->riseTrans($swe, $ipl, $star, $flags, $t, C::SE_CALC_MTRANSIT, $at, 0.0, 0.0, true);
            $lower = $this->riseTrans($swe, $ipl, $star, $flags, $t, C::SE_CALC_ITRANSIT, $at, 0.0, 0.0, true);
            if ($upper < $lower) {
                $transits[] = ['upper' => $upper, 'lower' => $lower];
                $fallback ??= $this->probe($swe, $ipl, $star, $flags, [$upper, $lower]);
            }
            $t = $lower + 0.001;
        }
        $this->reportFallbackOf($fallback);

        return $transits;
    }

    /**
     * Validates the body and sets the library state the searches read.
     *
     * @return array{0: SwissEph, 1: int, 2: string, 3: int} handle, body number, star name, ephemeris flag
     */
    private function prepare(PlanetBody|string $body, GeoPosition $at, ?CalculationOptions $options, string $event): array
    {
        if ($body instanceof PlanetBody) {
            $reason = match ($body) {
                PlanetBody::EARTH => 'the observer stands on the Earth',
                PlanetBody::ECL_NUT, PlanetBody::NPLANETS => 'it is not a body',
                default => null,
            };
            if ($reason !== null) {
                throw UnsupportedEventBodyException::for($body, $event, $reason);
            }
        } elseif (trim($body) === '') {
            throw new InvalidArgumentException('A fixed star name must not be empty.');
        }

        $ephemeris = ($options ?? CalculationOptions::fromConfig())->ephemeris;
        $swe = $this->library->swe($ephemeris); // applies the configured ephe path, and the JPL file for JPL
        $swe->setTopo($at->longitude, $at->latitude, $at->elevation);

        return $body instanceof PlanetBody
            ? [$swe, $body->value, '', (new CalculationOptions($ephemeris))->flags()]
            : [$swe, C::SE_FIXSTAR, trim($body), (new CalculationOptions($ephemeris))->flags()];
    }

    /** @return ?array{rise: ?float, set: ?float} */
    private function step(SwissEph $swe, int $ipl, string $star, int $flags, float $t, GeoPosition $at, int $rsmi, float $pressure, float $temperature): ?array
    {
        $rise = $this->riseTrans($swe, $ipl, $star, $flags, $t, C::SE_CALC_RISE | $rsmi, $at, $pressure, $temperature);
        $set = $this->riseTrans($swe, $ipl, $star, $flags, $t, C::SE_CALC_SET | $rsmi, $at, $pressure, $temperature);
        if ($set === null && $rise !== null) {
            $set = $this->riseTrans($swe, $ipl, $star, $flags, $rise, C::SE_CALC_SET | $rsmi, $at, $pressure, $temperature);
        }
        if ($rise !== null && $set !== null && $rise > $set) {
            $rise = null; // the rise after this setting: the next step finds it
        }

        return $rise === null && $set === null ? null : ['rise' => $rise, 'set' => $set];
    }

    /**
     * One swe_rise_trans() call: the time found, or null when the body does not rise or set
     * (rc -2). A library error, and for meridian transits any code but OK, throws.
     */
    private function riseTrans(SwissEph $swe, int $ipl, string $star, int $flags, float $t, int $rsmi, GeoPosition $at, float $pressure, float $temperature, bool $requireOk = false): ?float
    {
        $r = $swe->riseTrans($t, $ipl, $star, $flags, $rsmi, [$at->longitude, $at->latitude, $at->elevation], $pressure, $temperature);
        if ($r['rc'] === self::ERR || ($requireOk && $r['rc'] !== self::OK)) {
            throw new SwissEphException(trim($r['error']) ?: "swe_rise_trans() found no event (code {$r['rc']}).");
        }

        return $r['rc'] === self::OK ? $r['time'] : null;
    }

    /**
     * swetest's shortcut over days without rise or set: whether the body's declination keeps it
     * above or below the horizon all day with 2° to spare. As in swetest, a position the library
     * cannot compute is no answer: the search goes on, and the swe_rise_trans() of the same day
     * throws the library's error if it is one (false here keeps the two in step).
     */
    private function staysCircumpolar(SwissEph $swe, int $ipl, int $flags, float $t, GeoPosition $at): bool
    {
        try {
            $declination = $swe->calcUt($t, $ipl, $flags | C::SEFLG_EQUATORIAL)['xx'][1];
        } catch (SwissEphException) {
            return false;
        }
        $north = $at->latitude + $declination;
        $south = $at->latitude - $declination;

        return $north - 2 > 90 || $north + 2 < -90 || $south - 2 > 90 || $south + 2 < -90;
    }

    /**
     * swe_rise_trans() falls back to a less precise ephemeris without saying so. One
     * swe_calc_ut() of the body (of the Sun for a star) with the same flag at the start and at
     * each event found (until one shows a fallback: a long search may run past the files) tells
     * which ephemeris the library used. The searches probe each event as they find it, so the
     * probes run under their deadline and nothing accumulates.
     *
     * @param  list<?float>  $julianDays  null: no event
     */
    private function probe(SwissEph $swe, int $ipl, string $star, int $flags, array $julianDays): ?string
    {
        $events = array_filter($julianDays, static fn (?float $jd): bool => $jd !== null);

        return EphemerisCheck::probe($swe, $flags, $events, [$star === '' ? $ipl : C::SE_SUN]);
    }

    private function reportFallbackOf(?string $fallback): void
    {
        if ($fallback !== null) {
            $this->reportFallback($fallback);
        }
    }
}
