<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Enums\OccultationType;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Support\Occultations\OccultationsBuilder;

it('returns hybrid global occultations of the Sun', function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());

    $events = app(OccultationsBuilder::class)->forBody(PlanetBody::SUN)->global()->from('2023-01-01')->count(3)->get();

    expect(array_map(fn ($e) => [$e->type, $e->maxAt->format('Y-m-d')], $events->all()))->toBe([
        [OccultationType::HYBRID, '2023-04-20'],
        [OccultationType::ANNULAR, '2023-10-14'],
        [OccultationType::TOTAL, '2024-04-08'],
    ]);
});
