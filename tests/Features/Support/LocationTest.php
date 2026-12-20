<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Exceptions\InvalidLocationException;

it('accepts valid coordinates', function () {
    $p = GeoPosition::validated(-33.9, 18.4, 12.0, 'Cape Town');

    expect($p)->toEqual(new GeoPosition(-33.9, 18.4, 12.0, 'Cape Town'));
});

it('rejects latitude outside -90..90', function (float $lat) {
    GeoPosition::validated($lat, 0);
})->with([91.0, -90.5, NAN])->throws(InvalidLocationException::class, 'Latitude');

it('rejects longitude outside -180..180', function (float $lng) {
    GeoPosition::validated(52.2, $lng);
})->with([181.0, -180.5, INF])->throws(InvalidLocationException::class, 'Longitude');

it('rejects elevation outside -500..25000 m', function (float $elevation) {
    GeoPosition::validated(52.2, 21.0, $elevation);
})->with([-501.0, 25000.5])->throws(InvalidLocationException::class, 'Elevation');

it('accepts the boundary values', function () {
    expect(GeoPosition::validated(90, 180, 25000)->latitude)->toBe(90.0)
        ->and(GeoPosition::validated(-90, -180, -500)->elevation)->toBe(-500.0);
});
