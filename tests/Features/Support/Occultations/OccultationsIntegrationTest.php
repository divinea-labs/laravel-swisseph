<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Data\OccultationCollection;
use DivineaLabs\Swisseph\Data\OccultationEventData;
use DivineaLabs\Swisseph\Facades\Swisseph;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
});

it('returns a typed global occultation collection from the library', function () {
    $result = Swisseph::occultations()
        ->forStar('Aldebaran')
        ->global()
        ->from('2033-01-01')
        ->count(1)
        ->get();

    expect($result)->toBeInstanceOf(OccultationCollection::class);

    $first = $result->first();
    expect($first)->toBeInstanceOf(OccultationEventData::class);
    expect($first->magnitude)->toBeFloat();
    expect($first->maxAt->timezoneName)->toBe('UTC');
});

it('returns a typed local occultation collection from the library', function () {
    $result = Swisseph::occultations()
        ->forStar('Aldebaran')
        ->local(52.2, 21.0, 100.0)
        ->from('2034-01-01')
        ->count(1)
        ->get();

    expect($result)->toBeInstanceOf(OccultationCollection::class);

    $first = $result->first();
    expect($first?->isLocal())->toBeTrue();
    expect($first?->coreShadowKm)->toBeNull();
});
