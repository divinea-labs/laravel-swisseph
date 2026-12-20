<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Support\Calendar;

/*
 * swetest prints the time of maximum of a global solar eclipse without leading zeros
 * ("18:45: 4.1"); 0.x's text parser once dropped those eclipses. The library gives the
 * maximum as a Julian day: no text in between.
 */

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
});

it('returns the annular eclipse of 2 October 2024 (swetest: maximum at 18:45: 4.1)', function () {
    $eclipses = Swisseph::eclipses()->solar()->from('2024-01-01')->count(3)->get();

    expect(array_map(fn ($e) => $e->maxAt->format('Y-m-d H:i:s').' '.$e->type->value, $eclipses->all()))->toBe([
        '2024-04-08 18:17:20 total',
        '2024-10-02 18:45:04 annular',
        '2025-03-29 10:47:25 partial',
    ]);
    // swetest: 2460586.281298
    expect(Calendar::julianDay($eclipses->all()[1]->maxAt))->toEqualWithDelta(2460586.281298, 1e-6);
});
