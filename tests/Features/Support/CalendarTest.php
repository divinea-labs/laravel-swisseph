<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\Loader;
use DivineaLabs\Swisseph\Native\SwissEph;
use DivineaLabs\Swisseph\Support\Calendar;

/** One library handle for the whole file: loading it is the slow part of every dataset row. */
function calendarTestLibrary(): SwissEph
{
    static $swe = null;

    return $swe ??= new SwissEph(Loader::load(nativeLibraryPath()), nativeEpheDir());
}

it('converts J2000 to its Julian day', function () {
    expect(Calendar::julianDay(Carbon::parse('2000-01-01 12:00', 'UTC')))->toBe(2451545.0);
});

it('matches swetest for a BCE date', function () {
    $date = Calendar::fromYmd(-500, 5, 10)->setTime(5, 28, 9, 300000);

    expect(Calendar::julianDay($date))->toEqualWithDelta(1538567.727885, 1e-6);
});

it('converts a Julian day back to a date', function () {
    expect(Calendar::fromJulianDay(2299160.5)->format('Y-m-d'))->toBe('1582-10-15')
        ->and(Calendar::fromJulianDay(2451545.0)->format('Y-m-d H:i:s'))->toBe('2000-01-01 12:00:00')
        ->and(Calendar::fromJulianDay(2451545.0)->timezoneName)->toBe('UTC');
});

it('round-trips through julianDay', function () {
    $date = Carbon::parse('2024-03-05 17:42:11.250000', 'UTC');

    expect(Calendar::fromJulianDay(Calendar::julianDay($date))->diffInMilliseconds($date, true))->toBeLessThan(2);
});

it('rejects a non-finite Julian day', function (float $jd) {
    Calendar::fromJulianDay($jd);
})->with([NAN, INF, -INF])->throws(InvalidArgumentException::class, 'Julian day must be finite');

it('builds Gregorian and Julian calendar dates', function () {
    expect(Calendar::fromYmd(2024, 2, 29)->toDateString())->toBe('2024-02-29')
        ->and(Calendar::fromYmd(1582, 10, 4, true)->toDateString())->toBe('1582-10-14')
        ->and(Calendar::fromYmd(1, 1, 1, true)->toDateString())->toBe('0000-12-30');
});

it('matches swe_julday for a spread of dates, BCE included', function (int $y, int $m, int $d, int $h, int $i, int $s, int $us) {
    requireNativeLibrary();
    $swe = calendarTestLibrary();
    $date = Calendar::fromYmd($y, $m, $d)->setTime($h, $i, $s, $us);
    $hour = $h + $i / 60 + ($s + $us / 1e6) / 3600;

    expect(Calendar::julianDay($date))->toBe($swe->julday($y, $m, $d, $hour, C::SE_GREG_CAL));
})->with([
    [2024, 1, 1, 0, 0, 0, 0],
    [2000, 1, 1, 12, 0, 0, 0],
    [1582, 10, 15, 0, 0, 0, 0],
    [1582, 10, 4, 23, 59, 59, 999999],
    [1900, 2, 28, 6, 30, 0, 0],
    [1900, 3, 1, 18, 15, 30, 500000],
    [1, 1, 1, 0, 0, 0, 0],
    [0, 12, 31, 12, 0, 0, 0],
    [-1, 3, 1, 3, 3, 3, 3],
    [-100, 3, 1, 0, 0, 0, 0],
    [-100, 2, 28, 7, 7, 7, 7],
    [-400, 12, 25, 1, 2, 3, 4],
    [-500, 5, 10, 5, 28, 9, 300000],
    [-4712, 1, 1, 12, 0, 0, 0],
    [2400, 2, 29, 23, 59, 59, 999999],
    [9999, 12, 31, 23, 0, 0, 0],
]);
