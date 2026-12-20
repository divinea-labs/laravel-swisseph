<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Enums\EclipseScope;
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Exceptions\EclipseKindNotSetException;
use DivineaLabs\Swisseph\Exceptions\InvalidEclipseFilterException;
use DivineaLabs\Swisseph\Exceptions\InvalidLocationException;
use DivineaLabs\Swisseph\Exceptions\InvalidStepCountException;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Library;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

afterEach(fn () => Carbon::setTestNow());

it('throws when the kind is not set', function () {
    Swisseph::eclipses()->from('2026-01-01')->get();
})->throws(EclipseKindNotSetException::class);

it('rejects filters that do not apply to the kind', function (Closure $build, string $filter) {
    expect(fn () => $build()->get())->toThrow(InvalidEclipseFilterException::class, $filter);
})->with([
    'annular on lunar' => [fn () => Swisseph::eclipses()->lunar()->onlyAnnular(), 'onlyAnnular'],
    'hybrid on lunar' => [fn () => Swisseph::eclipses()->lunar()->onlyHybrid(), 'onlyHybrid'],
    'central on lunar' => [fn () => Swisseph::eclipses()->lunar()->onlyCentral(), 'onlyCentral'],
    'noncentral on lunar' => [fn () => Swisseph::eclipses()->lunar()->onlyNonCentral(), 'onlyNonCentral'],
    'penumbral on solar' => [fn () => Swisseph::eclipses()->solar()->onlyPenumbral(), 'onlyPenumbral'],
]);

it('rejects local lunar eclipses', function () {
    Swisseph::eclipses()->lunar()->local(52.2, 21.0)->from('2026-01-01')->get();
})->throws(InvalidEclipseFilterException::class, 'Lunar eclipses do not support local(): the package computes global lunar eclipses only; use global().');

it('rejects a local solar search whose filters exclude every local eclipse type', function (string ...$filters) {
    $b = Swisseph::eclipses()->solar()->local(52.2, 21.0)->from('2026-01-01');
    foreach ($filters as $f) {
        $b->{$f}();
    }
    $b->get();
})->with([
    'central' => ['onlyCentral'],
    'noncentral' => ['onlyNonCentral'],
    'hybrid' => ['onlyHybrid'],
    'hybrid and central' => ['onlyHybrid', 'onlyCentral'],
])->throws(InvalidEclipseFilterException::class, 'none would ever match');

it('accepts local solar filters that include a local eclipse type', function () {
    $events = Swisseph::eclipses()->solar()->local(32.7767, -96.797)->from('2024-01-01')->onlyHybrid()->onlyTotal()->get();

    expect($events->first()?->maxAt->format('Y-m-d'))->toBe('2024-04-08')
        ->and($events->first()?->scope)->toBe(EclipseScope::LOCAL);
});

it('rejects a count below one', function () {
    Swisseph::eclipses()->solar()->count(0);
})->throws(InvalidStepCountException::class);

it('validates the local place (latitude first)', function () {
    Swisseph::eclipses()->solar()->local(121.0, 21.0);
})->throws(InvalidLocationException::class);

it('reads a date string as UTC and converts a Carbon instance to UTC', function () {
    $fromString = Swisseph::eclipses()->lunar()->from('2025-03-14 06:00:00')->get()->first();
    // 07:30 in Warsaw is 06:30 UT, before the maximum at 06:58:46 UT; 07:30 UT is after it
    $fromCarbon = Swisseph::eclipses()->lunar()->from(Carbon::parse('2025-03-14 07:30:00', 'Europe/Warsaw'))->get()->first();
    $later = Swisseph::eclipses()->lunar()->from('2025-03-14 07:30:00')->get()->first();

    expect($fromString?->maxAt->format('Y-m-d'))->toBe('2025-03-14')
        ->and($fromCarbon?->julianDay)->toBe($fromString?->julianDay)
        ->and($later?->maxAt->format('Y-m-d'))->toBe('2025-09-07');
});

it('searches from now by default', function () {
    Carbon::setTestNow(Carbon::parse('2024-01-01', 'UTC'));

    expect(Swisseph::eclipses()->solar()->get()->first()?->maxAt->format('Y-m-d'))->toBe('2024-04-08');
});

it('uses the ephemeris of the options', function () {
    $swiss = Swisseph::eclipses()->solar()->from('2024-01-01')->get()->first();
    $moshier = Swisseph::eclipses()->solar()->from('2024-01-01')->options(new CalculationOptions(EphemerisKind::MOSHIER))->get()->first();

    expect($moshier?->julianDay)->not->toBe($swiss?->julianDay)
        ->and(abs($moshier->julianDay - $swiss->julianDay) * 86400)->toBeLessThan(5.0);
});
