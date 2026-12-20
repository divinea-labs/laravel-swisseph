<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\Section;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\Positions\PositionsRequest;
use DivineaLabs\Swisseph\Native\Positions\PositionsService;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

function positionsHousesRequest(array $overrides = []): PositionsRequest
{
    return new PositionsRequest(...array_merge([
        'at' => Carbon::parse('2024-01-01 12:00', 'UTC'),
        'bodies' => PositionsRequest::defaultBodies(),
        'location' => new GeoPosition(52.0, 21.0),
    ], $overrides));
}

it('leaves houses and house positions out unless requested', function () {
    $frame = app(PositionsService::class)->frame(positionsHousesRequest());

    expect($frame->houses)->toBeNull()
        ->and(array_filter($frame->bodies, fn ($b) => $b->housePosition !== null))->toBe([]);
});

it('fills the house cusps without house positions when only houses are requested', function () {
    $frame = app(PositionsService::class)->frame(positionsHousesRequest(['houses' => HouseSystems::PLACIDUS]));

    expect($frame->houses->cusps)->toHaveCount(12)
        ->and($frame->houses->angles->speeds)->toHaveCount(8)
        ->and(array_filter($frame->bodies, fn ($b) => $b->housePosition !== null))->toBe([]);
});

it('returns 36 sectors for Gauquelin', function () {
    $frame = app(PositionsService::class)->frame(positionsHousesRequest(['houses' => HouseSystems::GAUQUELIN_36_SECTORS, 'sections' => [Section::HOUSE_POSITION]]));

    expect($frame->houses->cusps)->toHaveCount(36)
        ->and($frame->houses->cuspSpeeds)->toHaveCount(36)
        // past sector 13: the 36 sectors, not 12 houses (swetest -b1.1.2024 -ut12 -p0 -fPlj -house21,52,G)
        ->and($frame->bodies['sun']->housePosition)->toEqualWithDelta(13.1817399, 1e-7);
});

it('falls back to Porphyry beyond the polar circle', function () {
    $frame = app(PositionsService::class)->frame(positionsHousesRequest(['location' => new GeoPosition(69.6496, 18.96), 'houses' => HouseSystems::PLACIDUS]));

    expect($frame->houses->used)->toBe(HouseSystems::PORPHYRY)
        ->and($frame->houses->fellBack())->toBeTrue()
        ->and($frame->houses->cusps)->toHaveCount(12);
});

it('does not leak houses into the next request', function () {
    $service = app(PositionsService::class);
    $service->frame(positionsHousesRequest(['houses' => HouseSystems::KOCH, 'sections' => [Section::HOUSE_POSITION]]));

    expect($service->frame(positionsHousesRequest())->toArray())->toBe($service->frame(positionsHousesRequest())->toArray())
        ->and($service->frame(positionsHousesRequest())->houses)->toBeNull();
});

it('rejects houses without a location and house positions without houses', function () {
    $service = app(PositionsService::class);

    expect(fn () => $service->frame(positionsHousesRequest(['location' => null, 'houses' => HouseSystems::PLACIDUS])))
        ->toThrow(InvalidArgumentException::class, 'Houses need a location')
        ->and(fn () => $service->frame(positionsHousesRequest(['sections' => [Section::HOUSE_POSITION]])))
        ->toThrow(InvalidArgumentException::class, 'House positions need a house system');
});

// Koch cannot place the mean apogee (ecliptic latitude -4.97°) at this instant and place: the
// library reports "Koch house position failed in circumpolar area" for that body alone. The frame
// leaves its house position null and keeps everything else (swetest -b15.6.1990 -ut8:30 -fPj
// -house21.0122,52.2297,K: Sun 10.6179098, mean apogee 0 with the error).
it('leaves the house position of a body the library cannot place null and keeps the frame', function () {
    $frame = app(PositionsService::class)->frame(positionsHousesRequest([
        'at' => Carbon::parse('1990-06-15 08:30', 'UTC'),
        'location' => new GeoPosition(52.2297, 21.0122),
        'houses' => HouseSystems::KOCH,
        'sections' => [Section::HOUSE_POSITION],
    ]));

    expect($frame->bodies['mean_apog']->housePosition)->toBeNull()
        ->and($frame->bodies['mean_apog']->ecliptic->latitude)->toEqualWithDelta(-4.9656194, 1e-6)
        ->and($frame->bodies['sun']->housePosition)->toEqualWithDelta(10.6179098, 1e-6)
        ->and($frame->bodies['pluto']->housePosition)->toEqualWithDelta(3.2538690, 1e-6)
        ->and($frame->houses->cusps[1])->toEqualWithDelta(153.4457509, 1e-6);
});
