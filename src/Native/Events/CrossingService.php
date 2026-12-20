<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native\Events;

use Closure;
use DivineaLabs\Swisseph\Data\CrossingData;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Exceptions\UnsupportedEventBodyException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\EphemerisCheck;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\SwissEph;
use DivineaLabs\Swisseph\Support\Calendar;
use DivineaLabs\Swisseph\Support\Ffi\Deadline;
use DivineaLabs\Swisseph\Support\Ffi\ReportsEphemerisFallback;
use InvalidArgumentException;

/**
 * Longitude crossings straight from the library: the Sun (swe_solcross_ut) and the Moon
 * (swe_mooncross_ut) reaching an ecliptic longitude, the Moon crossing the ecliptic
 * (swe_mooncross_node_ut) and a body reaching a heliocentric longitude (swe_helio_cross_ut, the
 * only search that also runs backwards). The library finds each crossing to 1 mas, with the
 * positions of the CalculationOptions (apparent by default) and, with a Sidereal mode, in the
 * sidereal zodiac.
 *
 * $count crossings in a row: each next search starts one second after (backwards: before) the
 * previous crossing. Each call is one synchronous block: the library state (ephe path, JPL file,
 * sidereal mode) is set, the searches run, Data is returned. swisseph.timeout is checked before
 * each search; a library error throws CalculationFailedException with its message; an ephemeris
 * fallback, seen in the return flags of one swe_calc_ut() of the body at each crossing, is
 * reported once per call.
 *
 * @internal
 */
final class CrossingService
{
    use ReportsEphemerisFallback;

    private const SECOND = 1 / 86400;

    /** What swe_helio_cross_ut() refuses (and ECL_NUT / NPLANETS, which are no bodies). */
    private const NO_HELIOCENTRIC = [
        PlanetBody::ECL_NUT, PlanetBody::SUN, PlanetBody::MOON, PlanetBody::MEAN_NODE, PlanetBody::TRUE_NODE,
        PlanetBody::MEAN_APOG, PlanetBody::OSCU_APOG, PlanetBody::INTP_APOG, PlanetBody::INTP_PERG, PlanetBody::NPLANETS,
    ];

    public function __construct(private readonly Library $library) {}

    /** Throws when the library has no heliocentric crossings of $body. */
    public static function assertHeliocentric(PlanetBody $body): void
    {
        if (in_array($body, self::NO_HELIOCENTRIC, true)) {
            throw UnsupportedEventBodyException::for($body, 'heliocentric crossings', 'it has no heliocentric orbit of its own');
        }
    }

    /** @return list<CrossingData> the next $count times the Sun reaches $longitude after $jdUt (UT) */
    public function sun(float $longitude, float $jdUt, int $count, ?Sidereal $sidereal = null, ?CalculationOptions $options = null): array
    {
        return $this->search(C::SE_SUN, $jdUt, $count, 1, $sidereal, $options, 0,
            static fn (SwissEph $swe, float $t, int $flags): CrossingData => self::crossing($swe->solcrossUt($longitude, $t, $flags)['jd']));
    }

    /** @return list<CrossingData> the next $count times the Moon reaches $longitude after $jdUt (UT) */
    public function moon(float $longitude, float $jdUt, int $count, ?Sidereal $sidereal = null, ?CalculationOptions $options = null): array
    {
        return $this->search(C::SE_MOON, $jdUt, $count, 1, $sidereal, $options, 0,
            static fn (SwissEph $swe, float $t, int $flags): CrossingData => self::crossing($swe->mooncrossUt($longitude, $t, $flags)['jd']));
    }

    /** @return list<CrossingData> the next $count times the Moon crosses the ecliptic after $jdUt (UT), with its position then */
    public function moonNode(float $jdUt, int $count, ?Sidereal $sidereal = null, ?CalculationOptions $options = null): array
    {
        return $this->search(C::SE_MOON, $jdUt, $count, 1, $sidereal, $options, 0,
            static function (SwissEph $swe, float $t, int $flags): CrossingData {
                $r = $swe->mooncrossNodeUt($t, $flags);

                return self::crossing($r['jd'], $r['longitude'], $r['latitude']);
            });
    }

    /**
     * @return list<CrossingData> the $count times $body reaches heliocentric $longitude after $jdUt (UT),
     *                            or, $backward, before it (latest first)
     */
    public function heliocentric(PlanetBody $body, float $longitude, float $jdUt, bool $backward, int $count, ?Sidereal $sidereal = null, ?CalculationOptions $options = null): array
    {
        self::assertHeliocentric($body);
        $dir = $backward ? -1 : 1;

        return $this->search($body->value, $jdUt, $count, $dir, $sidereal, $options, C::SEFLG_HELCTR,
            static fn (SwissEph $swe, float $t, int $flags): CrossingData => self::crossing($swe->helioCrossUt($body->value, $longitude, $t, $flags, $dir)['jd']));
    }

    /**
     * @param  int  $dir  1: forwards, -1: backwards
     * @param  int  $observer  the observer flag of the body's positions (the library adds it itself)
     * @param  Closure(SwissEph, float, int): CrossingData  $find  one library search from a start (UT) with the iflag
     * @return list<CrossingData>
     */
    private function search(int $body, float $jdUt, int $count, int $dir, ?Sidereal $sidereal, ?CalculationOptions $options, int $observer, Closure $find): array
    {
        if ($count < 1) {
            throw new InvalidArgumentException("The number of crossings must be >= 1, got {$count}.");
        }
        $options ??= CalculationOptions::fromConfig();
        $flags = $options->flags() | ($sidereal !== null ? C::SEFLG_SIDEREAL : 0);
        $deadline = Deadline::fromConfig();

        $swe = $this->library->swe($options->ephemeris); // applies the configured ephe path, and the JPL file for JPL
        $swe->setSidMode($sidereal->value ?? C::SE_SIDM_FAGAN_BRADLEY); // the library default
        $crossings = [];
        for ($i = 0, $t = $jdUt; $i < $count; $i++, $t = $crossing->julianDayUt + $dir * self::SECOND) {
            $deadline?->check();
            $crossings[] = $crossing = $find($swe, $t, $flags);
        }

        $this->probeFallback($swe, $body, $flags | $observer, $crossings);

        return $crossings;
    }

    private static function crossing(float $jdUt, ?float $longitude = null, ?float $latitude = null): CrossingData
    {
        return new CrossingData(Calendar::fromJulianDay($jdUt), $jdUt, $longitude, $latitude);
    }

    /**
     * The crossing functions return no ephemeris flags: one swe_calc_ut() of the body at each
     * crossing (until one shows a fallback) tells which ephemeris the library used.
     *
     * @param  list<CrossingData>  $crossings
     */
    private function probeFallback(SwissEph $swe, int $body, int $flags, array $crossings): void
    {
        $julianDays = array_map(static fn (CrossingData $c): float => $c->julianDayUt, $crossings);
        $fallback = EphemerisCheck::probe($swe, $flags, $julianDays, [$body]);
        if ($fallback !== null) {
            $this->reportFallback($fallback);
        }
    }
}
