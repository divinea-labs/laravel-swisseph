<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\Frame\BodyRef;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Section;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Exceptions\CalculationFailedException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\Positions\PositionsRequest;
use DivineaLabs\Swisseph\Native\Positions\PositionsService;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

function positionsSectionsRequest(array $overrides = []): PositionsRequest
{
    return new PositionsRequest(...array_merge([
        'at' => Carbon::parse('2024-01-01 12:00', 'UTC'),
        'bodies' => [BodyRef::planet(PlanetBody::SUN), BodyRef::planet(PlanetBody::MOON)],
    ], $overrides));
}

it('leaves sections that were not requested empty', function () {
    $sun = app(PositionsService::class)->frame(positionsSectionsRequest())->body(PlanetBody::SUN);

    expect($sun->equatorial)->toBeNull()
        ->and($sun->horizontal)->toBeNull()
        ->and($sun->cartesian)->toBeNull();
});

it('fills every requested section', function () {
    $sun = app(PositionsService::class)->frame(positionsSectionsRequest([
        'location' => new GeoPosition(52.2297, 21.0122, 100.0),
        'sections' => [Section::EQUATORIAL, Section::HORIZONTAL, Section::CARTESIAN],
    ]))->body(PlanetBody::SUN);

    expect($sun->equatorial)->not->toBeNull()
        ->and($sun->horizontal)->not->toBeNull()
        ->and($sun->cartesian)->not->toBeNull()
        ->and(array_keys($sun->cartesian->ecliptic))->toBe(['x', 'y', 'z', 'dx', 'dy', 'dz'])
        ->and(array_keys($sun->cartesian->equatorial))->toBe(['x', 'y', 'z', 'dx', 'dy', 'dz'])
        // the noon Sun in winter at Warsaw, low in the south-southwest (azimuth from south, westward):
        // swetest -b1.1.2024 -ut12 -p0 -fihk -geopos21.0122,52.2297,100
        ->and($sun->horizontal->azimuth)->toEqualWithDelta(18.9974934, 1e-7)
        ->and($sun->horizontal->trueAltitude)->toEqualWithDelta(12.7069273, 1e-7);
});

it('needs a location for horizontal coordinates', function () {
    app(PositionsService::class)->frame(positionsSectionsRequest(['sections' => [Section::HORIZONTAL]]));
})->throws(InvalidArgumentException::class, 'Horizontal coordinates need a location.');

it('refracts the apparent altitude with the given atmosphere only', function () {
    $location = new GeoPosition(52.2297, 21.0122, 100.0);
    $standard = app(PositionsService::class)->frame(positionsSectionsRequest(['location' => $location, 'sections' => [Section::HORIZONTAL]]));
    $thin = app(PositionsService::class)->frame(positionsSectionsRequest([
        'location' => $location,
        'sections' => [Section::HORIZONTAL],
        'atmosphere' => ['pressure' => 500.0, 'temperature' => 30.0],
    ]));

    $a = $standard->body(PlanetBody::SUN)->horizontal;
    $b = $thin->body(PlanetBody::SUN)->horizontal;
    expect($b->trueAltitude)->toBe($a->trueAltitude)
        ->and($b->azimuth)->toBe($a->azimuth)
        ->and($b->apparentAltitude - $b->trueAltitude)->toBeLessThan($a->apparentAltitude - $a->trueAltitude)
        ->and($b->apparentAltitude)->toBeGreaterThan($b->trueAltitude);
});

it('needs a centre body for planetocentric positions', function () {
    app(PositionsService::class)->frame(positionsSectionsRequest(['observer' => ObserverPosition::PLANETOCENTRIC]));
})->throws(InvalidArgumentException::class, 'Planetocentric positions need a centre body.');

it('fails with the library message when the centre body is also a computed body', function () {
    app(PositionsService::class)->frame(positionsSectionsRequest([
        'observer' => ObserverPosition::PLANETOCENTRIC,
        'center' => PlanetBody::MOON,
    ]));
})->throws(CalculationFailedException::class, 'ipl and iplctr (= 1) must not be identical');

it('records the centre body and computes the centre body positions from it', function () {
    $frame = app(PositionsService::class)->frame(positionsSectionsRequest([
        'observer' => ObserverPosition::PLANETOCENTRIC,
        'center' => PlanetBody::MARS,
        'bodies' => [BodyRef::planet(PlanetBody::JUPITER)],
    ]));
    $geocentric = app(PositionsService::class)->frame(positionsSectionsRequest(['bodies' => [BodyRef::planet(PlanetBody::JUPITER)]]));

    expect($frame->context->observer)->toBe(ObserverPosition::PLANETOCENTRIC)
        ->and($frame->context->center)->toBe(PlanetBody::MARS)
        ->and(abs($frame->body(PlanetBody::JUPITER)->ecliptic->longitude - $geocentric->body(PlanetBody::JUPITER)->ecliptic->longitude))
        ->toBeGreaterThan(1.0);
});

it('computes a custom ayanamsha from its value at the reference date', function () {
    $frame = app(PositionsService::class)->frame(positionsSectionsRequest([
        'at' => Carbon::parse('2000-01-01 12:00', 'UTC'),
        'ayanT0' => 2451545.0,
        'ayan0' => 23.5,
    ]));

    // the true ayanamsha adds the nutation in longitude to the mean value given at t0
    expect($frame->obliquity->nutationLongitude)->not->toBe(0.0)
        ->and($frame->context->ayanamsha)->toEqualWithDelta(23.5 + $frame->obliquity->nutationLongitude, 1e-9)
        ->and($frame->context->sidereal)->toBeNull()
        ->and($frame->context->flags & C::SEFLG_SIDEREAL)->toBe(C::SEFLG_SIDEREAL);
});

it('rejects an incomplete or ambiguous sidereal zodiac', function (array $overrides) {
    app(PositionsService::class)->frame(positionsSectionsRequest($overrides));
})->with([
    'reference date without value' => [['ayanT0' => 2451545.0]],
    'value without reference date' => [['ayan0' => 23.5]],
    'standard and custom' => [['sidereal' => Sidereal::LAHIRI, 'ayanT0' => 2451545.0, 'ayan0' => 23.5]],
])->throws(InvalidArgumentException::class);

it('relates the ecliptic and equatorial positions to the reference body', function () {
    $sun = BodyRef::planet(PlanetBody::SUN);
    $plain = app(PositionsService::class)->frame(positionsSectionsRequest(['sections' => [Section::EQUATORIAL]]));
    $difference = app(PositionsService::class)->frame(positionsSectionsRequest(['sections' => [Section::EQUATORIAL], 'relation' => [$sun, 'difference']]));
    $midpoint = app(PositionsService::class)->frame(positionsSectionsRequest(['sections' => [Section::EQUATORIAL], 'relation' => [$sun, 'midpoint']]));

    $moon = $plain->body(PlanetBody::MOON);
    $sunPosition = $plain->body(PlanetBody::SUN);
    // the Sun related to itself
    expect($difference->body(PlanetBody::SUN)->ecliptic->longitude)->toBe(0.0)
        ->and($difference->body(PlanetBody::SUN)->equatorial->declination)->toBe(0.0)
        ->and($midpoint->body(PlanetBody::SUN)->ecliptic->longitude)->toEqualWithDelta($sunPosition->ecliptic->longitude, 1e-12)
        // differences are signed within [-180, 180)
        ->and($difference->body(PlanetBody::MOON)->ecliptic->longitude)
        ->toEqualWithDelta($moon->ecliptic->longitude - $sunPosition->ecliptic->longitude, 1e-9)
        ->and($difference->body(PlanetBody::MOON)->ecliptic->longitude)->toBeGreaterThanOrEqual(-180.0)->toBeLessThan(180.0)
        ->and($midpoint->body(PlanetBody::MOON)->ecliptic->latitude)
        ->toEqualWithDelta(($moon->ecliptic->latitude + $sunPosition->ecliptic->latitude) / 2, 1e-12);
});

it('leaks no custom ayanamsha into the next sidereal request', function () {
    $service = app(PositionsService::class);
    $lahiri = positionsSectionsRequest(['sidereal' => Sidereal::LAHIRI, 'sections' => [Section::EQUATORIAL]]);

    $before = $service->frame($lahiri)->toArray();
    $service->frame(positionsSectionsRequest(['ayanT0' => 2451545.0, 'ayan0' => 10.0]));
    $after = $service->frame($lahiri)->toArray();

    expect($after)->toBe($before);
});

it('computes sections in every frame of a series', function () {
    $request = positionsSectionsRequest([
        'location' => new GeoPosition(52.2297, 21.0122, 100.0),
        'observer' => ObserverPosition::PLANETOCENTRIC,
        'center' => PlanetBody::MARS,
        'ayanT0' => 2451545.0,
        'ayan0' => 23.5,
        'sections' => [Section::EQUATORIAL, Section::HORIZONTAL, Section::CARTESIAN],
        'relation' => [BodyRef::planet(PlanetBody::JUPITER), 'midpoint'],
    ]);
    $frames = iterator_to_array(app(PositionsService::class)->frames($request, 3, 0.5));
    $lone = app(PositionsService::class)->frame(new PositionsRequest(...[
        ...get_object_vars($request),
        'at' => $frames[2]->at,
    ]));

    expect($frames[2]->toArray())->toBe($lone->toArray());
});

it('reports the obliquity and nutation of the date whatever the observer, zodiac or reference frame', function (array $overrides) {
    $service = app(PositionsService::class);
    $tropical = $service->frame(positionsSectionsRequest())->obliquity->toArray();
    // a fresh library state first, then after a tropical call at the same instant (no stale nutation either way)
    $first = $service->frame(positionsSectionsRequest($overrides))->obliquity->toArray();
    $service->frame(positionsSectionsRequest());
    $second = $service->frame(positionsSectionsRequest($overrides))->obliquity->toArray();

    expect($tropical['nutation_longitude'])->not->toBe(0.0)
        ->and($first)->toBe($tropical)
        ->and($second)->toBe($tropical);
})->with([
    'Lahiri' => [['sidereal' => Sidereal::LAHIRI]],
    'custom ayanamsha' => [['ayanT0' => 2451545.0, 'ayan0' => 23.5]],
    'J2000' => [['options' => new CalculationOptions(j2000: true)]],
    'topocentric' => [['observer' => ObserverPosition::TOPOCENTRIC, 'location' => new GeoPosition(52.2297, 21.0122, 100.0)]],
    'heliocentric' => [['observer' => ObserverPosition::HELIOCENTRIC]],
    'barycentric' => [['observer' => ObserverPosition::BARYCENTRIC]],
    'Mars-centric' => [['observer' => ObserverPosition::PLANETOCENTRIC, 'center' => PlanetBody::MARS, 'bodies' => [BodyRef::planet(PlanetBody::SUN)]]],
]);
