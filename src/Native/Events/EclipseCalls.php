<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native\Events;

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\Degrees;
use DivineaLabs\Swisseph\Native\EphemerisCheck;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\SwissEph;
use DivineaLabs\Swisseph\Native\SwissEphException;
use DivineaLabs\Swisseph\Support\Calendar;
use DivineaLabs\Swisseph\Support\Ffi\Deadline;
use InvalidArgumentException;

/**
 * One eclipse or occultation search of EclipseService / OccultationService: the library handle
 * with the state the search reads set, the ephemeris flag, swisseph.timeout, and the first
 * ephemeris fallback the library reported.
 *
 * The eclipse functions return eclipse flags, not the ephemeris they used, and their serr is
 * no reliable report of a fallback (a later message of the search overwrites it). So the
 * ephemeris is checked where the results are: one swe_calc_ut() of each body of the event at
 * its maximum. A fallback anywhere in a long search (say one that runs past the end of the
 * files) shows at the events found there.
 *
 * @internal
 */
final class EclipseCalls
{
    private const ERR = -1;

    /** The first fallback warning of the search, null when none. */
    private ?string $fallback = null;

    private function __construct(
        public readonly SwissEph $swe,
        public readonly int $flags,
        private readonly ?Deadline $deadline,
    ) {}

    /**
     * Sets the library state for a search: ephe path (JPL file for JPL), the observer for local searches
     * (0°, 0°, sea level otherwise, where swetest leaves it: kept for oracle parity). Only the ephemeris of the options
     * applies: the library computes eclipses from apparent positions.
     */
    public static function start(Library $library, int $count, ?CalculationOptions $options, ?GeoPosition $at = null): self
    {
        if ($count < 1) {
            throw new InvalidArgumentException("The number of events must be >= 1, got {$count}.");
        }
        $ephemeris = ($options ?? CalculationOptions::fromConfig())->ephemeris;
        $swe = $library->swe($ephemeris); // applies the configured ephe path, and the JPL file for JPL
        $swe->setTopo($at->longitude ?? 0.0, $at->latitude ?? 0.0, $at->elevation ?? 0.0);

        return new self($swe, (new CalculationOptions($ephemeris))->flags(), Deadline::fromConfig());
    }

    /** The first fallback the search met, null when it computed with the ephemeris asked for. */
    public function fallback(): ?string
    {
        return $this->fallback;
    }

    /** Throws once swisseph.timeout has passed: called before each search step. */
    public function tick(): void
    {
        $this->deadline?->check();
    }

    /**
     * Throws the library message when an eclipse function returned ERR.
     *
     * @param  array{rc: int, error: string}  $result
     */
    public function check(array $result, string $call): void
    {
        if ($result['rc'] === self::ERR) {
            $message = trim($result['error']);
            throw new SwissEphException($message !== '' ? $message : "{$call} failed.");
        }
    }

    /**
     * Notes the first fallback of the search: whether the library computes $bodies at the
     * maximum of an event found with another ephemeris than the one asked for.
     *
     * @param  list<int>  $bodies
     */
    public function probe(float $jdUt, array $bodies): void
    {
        $this->fallback ??= EphemerisCheck::probe($this->swe, $this->flags, [$jdUt], $bodies);
    }

    /** ΔT at a Julian day (UT), seconds. */
    public function deltaT(float $jdUt): float
    {
        return $this->swe->deltatEx($jdUt, $this->flags) * 86400.0;
    }

    /**
     * The longitude and latitude the Moon stands in the zenith of at $jdUt (swetest's place of
     * maximum of a lunar eclipse).
     *
     * @return array{0: float, 1: float}
     */
    public function moonZenith(float $jdUt): array
    {
        $moon = $this->swe->calcUt($jdUt, C::SE_MOON, $this->flags | C::SEFLG_EQUATORIAL);
        $this->note($moon);
        $longitude = Degrees::normalized($moon['xx'][0] - $this->swe->sidtime($jdUt) * 15.0);

        return [$longitude > 180.0 ? $longitude - 360.0 : $longitude, $moon['xx'][1]];
    }

    /** The instant of a contact Julian day (UT); null for 0, which the library leaves where there is none. */
    public static function instant(float $jdUt): ?Carbon
    {
        return $jdUt == 0.0 ? null : Calendar::fromJulianDay($jdUt);
    }

    /** The instant of a contact the library flags as visible from the place, else null. */
    public static function visibleInstant(int $eclipseFlags, int $visibleBit, float $jdUt): ?Carbon
    {
        return ($eclipseFlags & $visibleBit) !== 0 ? self::instant($jdUt) : null;
    }

    /** @param array{flags: int, warning: ?string} $calc a swe_calc_ut() result */
    private function note(array $calc): void
    {
        $this->fallback ??= EphemerisCheck::fallback($calc, $this->flags);
    }
}
