<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native;

use Carbon\CarbonInterface;
use Closure;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Data\HousePosition;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Exceptions\CalculationFailedException;
use DivineaLabs\Swisseph\Support\Calendar;
use DivineaLabs\Swisseph\Support\Ffi\ReportsEphemerisFallback;
use InvalidArgumentException;

/**
 * The house of an arbitrary ecliptic point (swe_house_pos), with the ARMC of the moment and place
 * and the true obliquity of the date (the mean one without nutation). A house is a division of
 * the observer's sky, the same in every zodiac: the library needs the tropical position of date,
 * so a sidereal point ($sidereal given) gets the ayanamsha of the date added back, and the
 * value is the one of the same tropical point. The point is always an ecliptic-of-date point;
 * the J2000 and ICRS options do not apply to it. An ephemeris fallback is reported through
 * swisseph.on_ephemeris_fallback, as for every calculation. A system the library cannot compute at the
 * latitude (Placidus, Koch beyond the polar circle) falls back to Porphyry, like houses.
 *
 * @internal
 */
final class HousePositionService
{
    use ReportsEphemerisFallback;

    public function __construct(private readonly Library $library) {}

    /** @param ?CalculationOptions $options null: CalculationOptions::fromConfig() */
    public function at(float $eclipticLongitude, float $eclipticLatitude, CarbonInterface $at, GeoPosition $location, HouseSystems $system, ?Sidereal $sidereal = null, ?CalculationOptions $options = null): HousePosition
    {
        if (! is_finite($eclipticLongitude) || ! is_finite($eclipticLatitude) || abs($eclipticLatitude) > 90.0) {
            throw new InvalidArgumentException("The point must have a finite ecliptic longitude and an ecliptic latitude from -90 to 90 degrees, got ({$eclipticLongitude}, {$eclipticLatitude}).");
        }
        $place = GeoPosition::validated($location->latitude, $location->longitude, $location->elevation, $location->place);
        $options ??= CalculationOptions::fromConfig();
        $swe = $this->library->swe($options->ephemeris);
        $jdUt = Calendar::julianDay($at);
        $flags = $options->flags() & ~(Constants::SEFLG_J2000 | Constants::SEFLG_ICRS);

        try {
            if ($sidereal !== null) {
                // the true ayanamsha (with nutation, unless the options leave it out): the library's
                // sidereal longitude is the mean tropical one minus the mean ayanamsha
                $swe->setSidMode($sidereal->value);
                $eclipticLongitude += $swe->ayanamsaExUt($jdUt, $flags);
            }

            $used = HouseCalls::houses($swe, $jdUt, $flags, $place, $system)['used'];
            $obliquity = HouseCalls::eclipticNutation($swe, $jdUt, $flags)[0]; // the mean one without nutation

            $value = self::resolver($swe, $used, $place, $jdUt, $flags, $obliquity)(Degrees::normalized($eclipticLongitude), $eclipticLatitude);
            // SE_ECL_NUT returns no sign of a missing file: one swe_calc_ut() of the Sun tells whether
            // the library has the requested ephemeris for the date (its obliquity, nutation and ΔT).
            // Not EphemerisCheck::probe(): a Sun the library cannot compute fails the call here.
            $fallback = ($flags & SwissEph::EPHEMERIS_MASK) === Constants::SEFLG_MOSEPH ? null
                : EphemerisCheck::fallback($swe->calcUt($jdUt, Constants::SE_SUN, $flags), $flags);
        } catch (SwissEphException $e) {
            throw new CalculationFailedException($e->getMessage(), 0, $e);
        }
        if ($fallback !== null) {
            $this->reportFallback($fallback);
        }

        return new HousePosition($value, $system, $used);
    }

    /**
     * swetest's house position (-fj) as a function of a tropical ecliptic point of date:
     * swe_house_pos() with the ARMC from the sidereal time at $place and the house system
     * actually used; $flags without sidereal, J2000 and ICRS bits. Sunshine houses
     * leave the Sun's declination in library state, which swe_house_pos() reads, so they are
     * computed first.
     *
     * @return Closure(float, float): float longitude, latitude → house position
     */
    public static function resolver(SwissEph $swe, HouseSystems $used, GeoPosition $place, float $jdUt, int $flags, float $obliquity): Closure
    {
        $armc = Degrees::normalized($swe->sidtime($jdUt) * 15.0 + $place->longitude);
        $system = $used->value;
        if (in_array($used, [HouseSystems::SUNSHINE, HouseSystems::SUNSHINE_ALTERNATIVE], true)) {
            $swe->housesEx($jdUt, $flags, $place->latitude, $place->longitude, $system);
        }

        return static fn (float $lon, float $lat): float => $swe->housePos($armc, $place->latitude, $obliquity, $system, $lon, $lat);
    }
}
