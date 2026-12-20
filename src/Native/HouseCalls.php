<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native;

use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\HouseSystems;

/**
 * The library calls houses and house positions share, made the same way for the frame
 * (PositionsService) and for a single point (HousePositionService).
 *
 * @internal
 */
final class HouseCalls
{
    /**
     * swe_houses_ex2() for $requested at $place, with the system the library actually used.
     *
     * The library has one fallback, and it is always Porphyry: when the requested system cannot
     * be computed at the latitude (Placidus, Koch, Gauquelin and the other time-based systems
     * within or very close to the polar circle) swehouse.c computes Porphyry cusps instead and
     * returns ERR with "… switched to Porphyry" (v2.10.04). So rc < 0 means Porphyry was used.
     *
     * @return array{rc: int, error: ?string, cusps: array<int, float>, ascmc: list<float>, cuspSpeeds: array<int, float>, ascmcSpeeds: list<float>, used: HouseSystems}
     */
    public static function houses(SwissEph $swe, float $jdUt, int $flags, GeoPosition $place, HouseSystems $requested): array
    {
        $h = $swe->housesEx2WithFallback($jdUt, $flags, $place->latitude, $place->longitude, $requested->value);

        return [...$h, 'used' => $h['rc'] < 0 ? HouseSystems::PORPHYRY : $requested];
    }

    /**
     * The obliquity and nutation of the date: [true obliquity, mean obliquity, nutation in
     * longitude, nutation in obliquity], degrees.
     *
     * They are properties of the date, not of the position: SE_ECL_NUT is asked with the
     * ephemeris and speed bits of $flags only. Observer, sidereal and J2000 bits would make the
     * library skip nutation (plaus_iflag sets SEFLG_NONUT for sidereal and J2000) and return
     * whatever an earlier call left behind; so would SEFLG_NONUT. Without nutation ($flags has
     * SEFLG_NONUT) the true obliquity is the mean one and the nutation 0.
     *
     * @return array{0: float, 1: float, 2: float, 3: float}
     */
    public static function eclipticNutation(SwissEph $swe, float $jdUt, int $flags): array
    {
        [$true, $mean, $nutationLongitude, $nutationObliquity] = $swe->calcUt($jdUt, Constants::SE_ECL_NUT, ($flags & SwissEph::EPHEMERIS_MASK) | Constants::SEFLG_SPEED)['xx'];

        return ($flags & Constants::SEFLG_NONUT) !== 0
            ? [$mean, $mean, 0.0, 0.0]
            : [$true, $mean, $nutationLongitude, $nutationObliquity];
    }
}
