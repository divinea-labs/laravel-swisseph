<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use InvalidArgumentException;

/**
 * Dates between Carbon (proleptic Gregorian, UTC, astronomical year numbering) and Julian days,
 * with the same arithmetic as the library's swe_julday() / swe_revjul().
 */
final class Calendar
{
    /** Julian day (UT) of $utc, proleptic Gregorian: swe_julday(y, m, d, hour, SE_GREG_CAL). */
    public static function julianDay(CarbonInterface $utc): float
    {
        $utc = $utc->copy()->utc();
        $hour = $utc->hour + $utc->minute / 60.0 + ($utc->second + $utc->micro / 1_000_000.0) / 3600.0;

        return self::julday($utc->year, $utc->month, $utc->day, $hour);
    }

    /** The UTC instant of a Julian day (UT), proleptic Gregorian, to the microsecond. */
    public static function fromJulianDay(float $jdUt): Carbon
    {
        if (! is_finite($jdUt)) {
            throw new InvalidArgumentException('Julian day must be finite, '.var_export($jdUt, true).' given.');
        }

        [$year, $month, $day, $hour] = self::revjul($jdUt, 1);
        $micros = (int) round($hour * 3_600_000_000);

        return Carbon::create($year, $month, $day, 0, 0, 0, 'UTC')->addMicroseconds($micros);
    }

    /** A Gregorian (or, with $julian, Julian calendar) date at 00:00 UTC. */
    public static function fromYmd(int $year, int $month, int $day, bool $julian = false): Carbon
    {
        if (! $julian) {
            return Carbon::create($year, $month, $day, 0, 0, 0, 'UTC');
        }

        // Julian calendar date → Julian day number → the same day in Carbon's calendar
        $a = intdiv(14 - $month, 12);
        $y = $year + 4800 - $a;
        $m = $month + 12 * $a - 3;
        $jdn = $day + intdiv(153 * $m + 2, 5) + 365 * $y + (int) floor($y / 4) - 32083;

        return Carbon::create(1970, 1, 1, 0, 0, 0, 'UTC')->addDays($jdn - 2440588);
    }

    /** swe_julday() with SE_GREG_CAL (swedate.c, same operations). */
    private static function julday(int $year, int $month, int $day, float $hour): float
    {
        $u = (float) $year;
        if ($month < 3) {
            $u -= 1;
        }
        $u0 = $u + 4712.0;
        $u1 = $month + 1.0;
        if ($u1 < 4) {
            $u1 += 12.0;
        }
        $jd = floor($u0 * 365.25) + floor(30.6 * $u1 + 0.000001) + $day + $hour / 24.0 - 63.5;
        $u2 = floor(abs($u) / 100) - floor(abs($u) / 400);
        if ($u < 0.0) {
            $u2 = -$u2;
        }
        $jd = $jd - $u2 + 2;
        if ($u < 0.0 && $u / 100 == floor($u / 100) && $u / 400 != floor($u / 400)) {
            $jd -= 1.0;
        }

        return $jd;
    }

    /**
     * swe_revjul(): calendar date and hour of a Julian day number (swedate.c, same operations).
     *
     * @return array{0: int, 1: int, 2: int, 3: float} year, month, day, hour
     */
    public static function revjul(float $jd, int $gregflag): array
    {
        $u0 = $jd + 32082.5;
        if ($gregflag === 1) { // SE_GREG_CAL
            $u1 = $u0 + floor($u0 / 36525.0) - floor($u0 / 146100.0) - 38.0;
            if ($jd >= 1830691.5) {
                $u1 += 1;
            }
            $u0 = $u0 + floor($u1 / 36525.0) - floor($u1 / 146100.0) - 38.0;
        }
        $u2 = floor($u0 + 123.0);
        $u3 = floor(($u2 - 122.2) / 365.25);
        $u4 = floor(($u2 - floor(365.25 * $u3)) / 30.6001);
        $jmon = (int) ($u4 - 1.0);
        if ($jmon > 12) {
            $jmon -= 12;
        }
        $jday = (int) ($u2 - floor(365.25 * $u3) - floor(30.6001 * $u4));
        $jyear = (int) ($u3 + floor(($u4 - 2.0) / 12.0) - 4800);
        $jut = ($jd - floor($jd + 0.5) + 0.5) * 24.0;

        return [$jyear, $jmon, $jday, $jut];
    }
}
