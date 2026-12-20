<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Tests\Support;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use DivineaLabs\Swisseph\Support\Calendar;

/**
 * Test-only: dates between Carbon and the swetest oracle. Carbon (PHP) dates are proleptic Gregorian; swetest reads a
 * -b date before 1582-10-15 as Julian unless it ends in "greg", and then prints the dates of the
 * run in the Julian calendar. The oracle sends Gregorian dates, so swetest prints Gregorian.
 */
final class SwetestCalendar
{
    /** The -b value (without the "b") for $date: "d.m.Y", plus "greg" before the reform. */
    public static function dateArgument(CarbonInterface $date): string
    {
        $value = $date->format('d.m.Y');

        // swetest's own rule for which calendar a -b date is in
        return $date->year * 10000 + $date->month * 100 + $date->day < 15821015 ? $value.'greg' : $value;
    }

    /**
     * A date swetest printed, at 00:00 UTC: "d.m.Y" with any signed year ("1.01.-500", "12.08.0800")
     * and swetest's calendar suffix: "greg", or "jul" / "j" (positions T column) for a Julian
     * calendar date, which is converted to the Gregorian one. Null when $token is not a date.
     */
    public static function date(string $token): ?Carbon
    {
        if (preg_match('/^(\d{1,2})\.(\d{1,2})\.(-?\d+)(jul|greg|j)?$/', trim($token), $m) !== 1) {
            return null;
        }

        return self::fromYmd((int) $m[3], (int) $m[2], (int) $m[1], ($m[4] ?? '') === 'jul' || ($m[4] ?? '') === 'j');
    }

    /** A Gregorian (or, with $julian, Julian calendar) date at 00:00 UTC. */
    public static function fromYmd(int $year, int $month, int $day, bool $julian = false): Carbon
    {
        return Calendar::fromYmd($year, $month, $day, $julian);
    }

    /**
     * $date (as date() reads it, or a Carbon day) at swetest's time "H:i:s[.f]" (hours may be
     * space-trimmed to one digit), in UTC. Null when either is not what swetest prints.
     */
    public static function dateTime(string|Carbon|null $date, string $time): ?Carbon
    {
        $day = is_string($date) ? self::date($date) : $date;
        if ($day === null || preg_match('/^(\d{1,2}):(\d{2}):(\d{2})(?:\.(\d+))?$/', trim($time), $m) !== 1) {
            return null;
        }
        $micros = (int) str_pad(substr($m[4] ?? '0', 0, 6), 6, '0', STR_PAD_RIGHT);

        return $day->copy()->setTime((int) $m[1], (int) $m[2], (int) $m[3], $micros);
    }
}
