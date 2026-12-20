<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Tests\Support\SwetestCalendar;

it('reads swetest dates into Gregorian days', function (string $token, ?string $expected) {
    expect(SwetestCalendar::date($token)?->format('Y-m-d'))->toBe($expected);
})->with([
    'modern, space-padded day' => [' 6.09.2026', '2026-09-06'],
    'year below 1000' => ['12.08.0800', '0800-08-12'],
    'BCE' => ['1.01.-500', '-0500-01-01'],
    'explicit Gregorian' => ['24.01.1200greg', '1200-01-24'],
    'Julian (eclipse suffix)' => ['17.01.1200jul', '1200-01-24'],
    'Julian (T column suffix)' => ['08.10.1499j', '1499-10-17'],
    'last Julian day' => ['4.10.1582jul', '1582-10-14'],
    'BCE Julian' => ['15.05.-500jul', '-0500-05-10'],
    'not a date' => ['12:00:00', null],
    'unknown suffix' => ['1.01.2000x', null],
]);

it('reads swetest times, including one-digit hours and fractions', function () {
    expect(SwetestCalendar::dateTime('1.01.0800', '3:04:05.25')?->format('Y-m-d H:i:s.u'))->toBe('0800-01-01 03:04:05.250000')
        ->and(SwetestCalendar::dateTime('1.01.0800', '-'))->toBeNull();
});

it('sends dates before the reform with swetest\'s "greg" suffix', function (string $date, string $expected) {
    expect(SwetestCalendar::dateArgument(Carbon::parse($date, 'UTC')))->toBe($expected);
})->with([
    ['1582-10-14', '14.10.1582greg'],
    ['1582-10-15', '15.10.1582'],
    ['-0044-03-15', '15.03.-0044greg'],
]);
