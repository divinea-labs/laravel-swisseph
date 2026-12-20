<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Facades\Swisseph;

/*
 * A local occultation that happens (partly) by daylight carries its visibility (swetest tags
 * it "total(daytime)", "total(sunset)", "partial(sunrise)"; 0.x's text parser once dropped them).
 */

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
});

it('returns local occultations that happen by daylight, with their visibility', function () {
    $events = Swisseph::occultations()->forBody(PlanetBody::MARS)->local(52.0, 21.0)->from('2000-01-01')->count(6)->get()->all();

    expect(array_map(fn ($e) => $e->maxAt->format('Y-m-d').' '.($e->visibility?->value ?? 'night'), $events))->toBe([
        '2000-08-28 night',
        '2006-07-27 sunset',
        '2007-12-24 night',
        '2008-05-10 daytime',
        '2013-05-09 daytime',
        '2022-12-08 night',
    ]);
});
