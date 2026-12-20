<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\Frame\BodyRef;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Data\HousePosition;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Section;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Exceptions\CalculationFailedException;
use DivineaLabs\Swisseph\Exceptions\EphemerisFallbackException;
use DivineaLabs\Swisseph\Exceptions\InvalidLocationException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\Positions\PositionsRequest;
use DivineaLabs\Swisseph\Native\Positions\PositionsService;
use DivineaLabs\Swisseph\Swisseph;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

function housePositionSunFrame(HouseSystems $system, GeoPosition $place, ?Sidereal $sidereal = null)
{
    return app(PositionsService::class)->frame(new PositionsRequest(
        at: Carbon::parse('2024-01-01 12:00', 'UTC'),
        bodies: PositionsRequest::defaultBodies(),
        location: $place,
        houses: $system,
        sections: [Section::HOUSE_POSITION],
        sidereal: $sidereal,
    ));
}

it('gives the Sun\'s ecliptic point the house position of the Sun in the frame', function (HouseSystems $system) {
    $place = new GeoPosition(52.0, 21.0);
    $sun = housePositionSunFrame($system, $place)->bodies['sun'];

    $result = app(Swisseph::class)->housePosition($sun->ecliptic->longitude, $sun->ecliptic->latitude, Carbon::parse('2024-01-01 12:00', 'UTC'), $place, $system);

    expect($result)->toBeInstanceOf(HousePosition::class)
        ->and($result->value)->toEqualWithDelta($sun->housePosition, 1e-9)
        ->and($result->requested)->toBe($system)
        ->and($result->used)->toBe($system);
})->with([HouseSystems::PLACIDUS, HouseSystems::KOCH, HouseSystems::WHOLE_SIGN, HouseSystems::SUNSHINE, HouseSystems::GAUQUELIN_36_SECTORS]);

it('follows the Sun in the sidereal frame', function () {
    $place = new GeoPosition(52.0, 21.0);
    $sun = housePositionSunFrame(HouseSystems::PLACIDUS, $place, Sidereal::LAHIRI)->bodies['sun'];

    $result = app(Swisseph::class)->housePosition($sun->ecliptic->longitude, $sun->ecliptic->latitude, Carbon::parse('2024-01-01 12:00', 'UTC'), $place, HouseSystems::PLACIDUS, Sidereal::LAHIRI);

    expect($result->value)->toEqualWithDelta($sun->housePosition, 1e-9);
});

it('puts the first cusp at 1.0', function () {
    $place = new GeoPosition(52.0, 21.0);
    $cusp1 = housePositionSunFrame(HouseSystems::PLACIDUS, $place)->houses->cusp(1);

    $result = app(Swisseph::class)->housePosition($cusp1, 0.0, Carbon::parse('2024-01-01 12:00', 'UTC'), $place, HouseSystems::PLACIDUS);

    expect($result->value)->toEqualWithDelta(1.0, 1e-6);
});

it('falls back to Porphyry beyond the polar circle and says so', function (HouseSystems $system) {
    $at = Carbon::parse('2024-01-01 12:00', 'UTC');
    $tromso = new GeoPosition(69.6496, 18.96);
    $result = app(Swisseph::class)->housePosition(100.0, 0.0, $at, $tromso, $system);

    expect($result->requested)->toBe($system)
        ->and($result->used)->toBe(HouseSystems::PORPHYRY)
        ->and($result->value)->toBe(app(Swisseph::class)->housePosition(100.0, 0.0, $at, $tromso, HouseSystems::PORPHYRY)->value);
})->with([
    'Placidus' => [HouseSystems::PLACIDUS],
    'Koch' => [HouseSystems::KOCH],
]);

it('gives a Gauquelin sector past 13 (36 sectors)', function () {
    // swetest -b1.1.2024 -ut12 -p0 -fPlj -house21,52,G: Sun in sector 13.1817399
    $sun = housePositionSunFrame(HouseSystems::GAUQUELIN_36_SECTORS, new GeoPosition(52.0, 21.0))->bodies['sun'];

    $result = app(Swisseph::class)->housePosition($sun->ecliptic->longitude, $sun->ecliptic->latitude, Carbon::parse('2024-01-01 12:00', 'UTC'), new GeoPosition(52.0, 21.0), HouseSystems::GAUQUELIN_36_SECTORS);

    expect($result->value)->toEqualWithDelta(13.1817399, 1e-7);
});

it('places a point of date the same with J2000 or ICRS options, which do not apply to it', function (CalculationOptions $options) {
    $house = fn (?CalculationOptions $o) => app(Swisseph::class)->housePosition(100.0, 1.5, Carbon::parse('2024-01-01 12:00', 'UTC'), new GeoPosition(52.0, 21.0), HouseSystems::PLACIDUS, options: $o)->value;

    expect($house($options))->toBe($house(new CalculationOptions));
})->with([
    'J2000' => [new CalculationOptions(j2000: true)],
    'ICRS' => [new CalculationOptions(icrs: true)],
]);

it('rejects a location outside the library\'s ranges', function () {
    app(Swisseph::class)->housePosition(100.0, 0.0, Carbon::parse('2024-01-01 12:00', 'UTC'), new GeoPosition(95.0, 0.0), HouseSystems::PLACIDUS);
})->throws(InvalidLocationException::class);

/** The frame at the review's moment (Warsaw, 2026-12-20 12:00 UT, Placidus) with house positions. */
function housePositionWarsawFrame(?Sidereal $sidereal = null, CalculationOptions $options = new CalculationOptions, ObserverPosition $observer = ObserverPosition::GEOCENTRIC)
{
    return app(PositionsService::class)->frame(new PositionsRequest(
        at: Carbon::parse('2026-12-20 12:00', 'UTC'),
        bodies: PositionsRequest::defaultBodies(),
        location: new GeoPosition(52.2297, 21.0122),
        observer: $observer,
        sidereal: $sidereal,
        sections: [Section::HOUSE_POSITION],
        houses: HouseSystems::PLACIDUS,
        options: $options,
    ));
}

it('places every body in the same house in the sidereal zodiac as in the tropical one', function (?Sidereal $sidereal, CalculationOptions $options) {
    $tropical = housePositionWarsawFrame();
    $other = housePositionWarsawFrame($sidereal, $options);

    foreach ($tropical->bodies as $key => $body) {
        expect($other->bodies[$key]->housePosition)->toEqualWithDelta($body->housePosition, 1e-9, $key);
    }
})->with([
    'Lahiri' => [Sidereal::LAHIRI, new CalculationOptions],
    'Fagan/Bradley' => [Sidereal::FAGAN_BRADLEY, new CalculationOptions],
    'J2000' => [null, new CalculationOptions(j2000: true)],
    'ICRS' => [null, new CalculationOptions(icrs: true)],
    'Lahiri, J2000' => [Sidereal::LAHIRI, new CalculationOptions(j2000: true)],
]);

it('puts the Sun between the sidereal frame\'s own cusps of its house', function () {
    // the review's case: sidereal Sun 244.37° between cusp 8 (228.66°) and cusp 9 (247.08°)
    $frame = housePositionWarsawFrame(Sidereal::LAHIRI);
    $sun = $frame->body(PlanetBody::SUN);
    $house = (int) floor($sun->housePosition);
    $from = $frame->houses->cusp($house);
    $to = $frame->houses->cusp($house % 12 + 1);

    expect($house)->toBe(8)
        ->and(fmod($sun->ecliptic->longitude - $from + 360.0, 360.0))->toBeLessThan(fmod($to - $from + 360.0, 360.0));
});

it('gives a sidereal point the house of the same tropical point', function () {
    $place = new GeoPosition(52.2297, 21.0122);
    $at = Carbon::parse('2026-12-20 12:00', 'UTC');
    $tropical = housePositionWarsawFrame()->body(PlanetBody::SUN);
    $sidereal = housePositionWarsawFrame(Sidereal::LAHIRI)->body(PlanetBody::SUN);

    $fromSidereal = app(Swisseph::class)->housePosition($sidereal->ecliptic->longitude, $sidereal->ecliptic->latitude, $at, $place, HouseSystems::PLACIDUS, Sidereal::LAHIRI);
    $fromTropical = app(Swisseph::class)->housePosition($tropical->ecliptic->longitude, $tropical->ecliptic->latitude, $at, $place, HouseSystems::PLACIDUS);

    expect($fromSidereal->value)->toEqualWithDelta($tropical->housePosition, 1e-7)
        ->and($fromTropical->value)->toEqualWithDelta($tropical->housePosition, 1e-9)
        ->and($fromSidereal->value)->toEqualWithDelta(8.84166, 1e-5);
});

it('rejects house positions for an observer away from the Earth', function (ObserverPosition $observer, ?PlanetBody $center) {
    app(PositionsService::class)->frame(new PositionsRequest(
        at: Carbon::parse('2026-12-20 12:00', 'UTC'),
        bodies: [BodyRef::planet(PlanetBody::MARS)],
        location: new GeoPosition(52.2297, 21.0122),
        observer: $observer,
        center: $center,
        sections: [Section::HOUSE_POSITION],
        houses: HouseSystems::PLACIDUS,
    ));
})->with([
    'heliocentric' => [ObserverPosition::HELIOCENTRIC, null],
    'barycentric' => [ObserverPosition::BARYCENTRIC, null],
    'planetocentric' => [ObserverPosition::PLANETOCENTRIC, PlanetBody::JUPITER],
])->throws(InvalidArgumentException::class, 'House positions are not available for a');

it('names the point eclipticLongitude and eclipticLatitude', function () {
    $result = app(Swisseph::class)->housePosition(
        eclipticLongitude: 100.0,
        eclipticLatitude: 0.0,
        at: Carbon::parse('2024-01-01 12:00', 'UTC'),
        location: new GeoPosition(52.0, 21.0),
        system: HouseSystems::PLACIDUS,
    );

    expect($result->value)->toBeGreaterThanOrEqual(1.0)->toBeLessThan(13.0);
});

it('takes calculation options like the frame', function () {
    $options = new CalculationOptions(noNutation: true);
    $sun = housePositionWarsawFrame(options: $options)->body(PlanetBody::SUN);

    $result = app(Swisseph::class)->housePosition($sun->ecliptic->longitude, $sun->ecliptic->latitude, Carbon::parse('2026-12-20 12:00', 'UTC'), new GeoPosition(52.2297, 21.0122), HouseSystems::PLACIDUS, options: $options);

    expect($result->value)->toEqualWithDelta($sun->housePosition, 1e-9);
});

it('reports an ephemeris fallback', function () {
    config()->set('swisseph.on_ephemeris_fallback', 'throw');
    config()->set('swisseph.ephemeris_dir', sys_get_temp_dir().'/swisseph-no-such-dir');

    app(Swisseph::class)->housePosition(100.0, 0.0, Carbon::parse('2024-01-01 12:00', 'UTC'), new GeoPosition(52.0, 21.0), HouseSystems::PLACIDUS);
})->throws(EphemerisFallbackException::class);

it('fails when the library cannot compute the Sun the fallback check asks for', function () {
    // no files and a date past the Moshier range: swe_calc_ut(Sun) returns an error, the houses do not
    config()->set('swisseph.ephemeris_dir', sys_get_temp_dir().'/swisseph-no-such-dir');

    app(Swisseph::class)->housePosition(100.0, 0.0, Carbon::parse('4000-01-01 12:00', 'UTC'), new GeoPosition(52.0, 21.0), HouseSystems::PLACIDUS);
})->throws(CalculationFailedException::class, 'swe_calc_ut(body=0)');

it('rejects a point that is not a finite ecliptic position', function (float $longitude, float $latitude) {
    app(Swisseph::class)->housePosition($longitude, $latitude, Carbon::parse('2024-01-01 12:00', 'UTC'), new GeoPosition(52.0, 21.0), HouseSystems::PLACIDUS);
})->with([
    'NaN longitude' => [NAN, 0.0],
    'infinite longitude' => [INF, 0.0],
    '-infinite longitude' => [-INF, 0.0],
    'infinite latitude' => [100.0, INF],
    'NaN latitude' => [100.0, NAN],
    'latitude over 90' => [100.0, 90.5],
    'latitude under -90' => [100.0, -91.0],
])->throws(InvalidArgumentException::class, 'ecliptic');

// One point asked for directly is not a frame: the failure is the answer, so it throws.
it('fails for a point the house system cannot place', function () {
    expect(fn () => app(Swisseph::class)->housePosition(
        eclipticLongitude: 234.9350009,
        eclipticLatitude: -4.9656194,
        at: Carbon::parse('1990-06-15 08:30', 'UTC'),
        location: new GeoPosition(52.2297, 21.0122),
        system: HouseSystems::KOCH,
    ))->toThrow(CalculationFailedException::class, 'Koch house position failed');
});

it('keeps the house position Swiss Ephemeris computes alongside a warning', function (HouseSystems $system) {
    // swe_house_pos fills serr with "using simplified algorithm for system L/Q" while returning a valid
    // position; only a returned 0 is a failure.
    $place = new GeoPosition(52.2297, 21.0122);
    $frame = housePositionSunFrame($system, $place);

    foreach ($frame->bodies as $body) {
        expect($body->housePosition)->not->toBeNull()
            ->and($body->housePosition)->toBeGreaterThanOrEqual(1.0)->toBeLessThan(13.0);
    }

    $sun = $frame->bodies['sun'];
    $house = (int) floor($sun->housePosition);
    $from = $frame->houses->cusp($house);
    $to = $frame->houses->cusp($house % 12 + 1);
    $span = fmod($to - $from + 360.0, 360.0);
    $offset = fmod($sun->ecliptic->longitude - $from + 360.0, 360.0);

    // the simplified algorithm places a point between the system's own cusps
    expect($offset)->toBeLessThan($span);
})->with([HouseSystems::PULLEN_S_DELTA, HouseSystems::PULLEN_S_RATIO]);
