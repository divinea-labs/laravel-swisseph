<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native;

/**
 * Angle arithmetic of the library (swephlib.c), in PHP: the calls it would cost through FFI
 * outweigh the work.
 *
 * @internal
 */
final class Degrees
{
    /** swe_degnorm(): [0, 360), values within 1e-13 of a full turn are 0. */
    public static function normalized(float $degrees): float
    {
        $d = fmod($degrees, 360.0);
        if (abs($d) < 1e-13) {
            $d = 0.0;
        }

        return $d < 0.0 ? $d + 360.0 : $d;
    }

    /** swe_difdeg2n(): $a − $b in [-180, 180). */
    public static function signedArc(float $a, float $b): float
    {
        $d = self::normalized($a - $b);

        return $d >= 180.0 ? $d - 360.0 : $d;
    }
}
