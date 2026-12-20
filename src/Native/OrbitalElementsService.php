<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native;

use DivineaLabs\Swisseph\Data\OrbitalElementsData;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Exceptions\UnsupportedEventBodyException;
use DivineaLabs\Swisseph\Support\Calendar;
use DivineaLabs\Swisseph\Support\Ffi\ReportsEphemerisFallback;

/**
 * Osculating orbital elements straight from swe_get_orbital_elements(), relative to the mean
 * ecliptic J2000: heliocentric for the planets and asteroids, geocentric for the Moon, of the
 * Earth-Moon barycentre for the Earth.
 *
 * One synchronous block per call: the library state (ephe path, JPL file) is set, the instant
 * (UT) is turned into ephemeris time with the library's ΔT, as swetest -orbel -ut does. Only the
 * ephemeris of the CalculationOptions is used. A library error throws CalculationFailedException
 * with its message; an ephemeris fallback is reported after the call.
 *
 * @internal
 */
final class OrbitalElementsService
{
    use ReportsEphemerisFallback;

    private const ERR = -1;

    /** Points without an orbit of their own (and ECL_NUT / NPLANETS, which are no bodies). */
    private const REJECTED = [
        PlanetBody::SUN, PlanetBody::ECL_NUT, PlanetBody::NPLANETS, PlanetBody::MEAN_NODE, PlanetBody::TRUE_NODE,
        PlanetBody::MEAN_APOG, PlanetBody::OSCU_APOG, PlanetBody::INTP_APOG, PlanetBody::INTP_PERG,
    ];

    public function __construct(private readonly Library $library) {}

    /** Throws when $body has no orbit the library computes elements of. */
    public static function assertSupported(PlanetBody $body): void
    {
        if (in_array($body, self::REJECTED, true)) {
            throw UnsupportedEventBodyException::for($body, 'orbital elements', 'it has no orbit of its own');
        }
    }

    public function elements(PlanetBody $body, float $jdUt, ?CalculationOptions $options = null): OrbitalElementsData
    {
        self::assertSupported($body);
        $ephemeris = ($options ?? CalculationOptions::fromConfig())->ephemeris;
        $flags = (new CalculationOptions($ephemeris))->flags();
        $swe = $this->library->swe($ephemeris); // applies the configured ephe path, and the JPL file for JPL

        $r = $swe->orbitalElements($jdUt + $swe->deltatEx($jdUt, $flags), $body->value, $flags);
        if ($r['rc'] === self::ERR) {
            $message = trim($r['error']);
            throw new SwissEphException($message !== '' ? $message : 'swe_get_orbital_elements() failed.');
        }
        $this->probeFallback($swe, $body, $jdUt, $flags);
        $e = $r['elements'];

        return new OrbitalElementsData(
            body: $body,
            semiAxis: $e[0],
            eccentricity: $e[1],
            inclination: $e[2],
            ascendingNode: $e[3],
            argPericenter: $e[4],
            pericenter: $e[5],
            meanLongitude: $e[9],
            meanAnomaly: $e[6],
            eccentricAnomaly: $e[8],
            trueAnomaly: $e[7],
            timePericenterJd: $e[14],
            timePericenterAt: Calendar::fromJulianDay($e[14] - $swe->deltatEx($e[14], $flags)),
            distPericenter: $e[15],
            distApocenter: $e[16],
            meanDailyMotion: $e[11],
            siderealPeriodYears: $e[10],
            tropicalPeriodYears: $e[12],
            synodicCycleDays: $e[13],
        );
    }

    /**
     * swe_get_orbital_elements() returns no ephemeris flags: one swe_calc_ut() of the body with
     * the same ephemeris tells which one the library used.
     */
    private function probeFallback(SwissEph $swe, PlanetBody $body, float $jdUt, int $flags): void
    {
        $fallback = EphemerisCheck::probe($swe, $flags, [$jdUt], [$body->value]);
        if ($fallback !== null) {
            $this->reportFallback($fallback);
        }
    }
}
