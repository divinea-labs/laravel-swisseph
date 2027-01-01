<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\AstroTimeFrame;
use DivineaLabs\Swisseph\Data\Frame\BodyRef;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\Positions\PositionsRequest;
use DivineaLabs\Swisseph\Native\Positions\PositionsService;
use DivineaLabs\Swisseph\Tests\Support\SwetestOracle;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

function positionsOracleFrame(array $bodies = [], ?CalculationOptions $options = null, ?GeoPosition $location = null, ObserverPosition $observer = ObserverPosition::GEOCENTRIC, ?Sidereal $sidereal = null): AstroTimeFrame
{
    return app(PositionsService::class)->frame(new PositionsRequest(
        at: Carbon::parse('2024-01-01 12:00', 'UTC'),
        location: $location,
        bodies: $bodies !== [] ? $bodies : PositionsRequest::defaultBodies(),
        observer: $observer,
        sidereal: $sidereal,
        options: $options ?? new CalculationOptions,
    ));
}

/**
 * Longitude, latitude, distance and the three speeds of every body against swetest -fPlbRss
 * (7 printed decimals for angles, 9 for distances).
 *
 * @param  list<string>  $args
 */
function expectEclipticLikeOracle(AstroTimeFrame $frame, array $args): void
{
    $rows = SwetestOracle::positions(array_merge(['b1.1.2024', 'ut12', 'head'], ['fPlbRss'], $args));
    $bodies = array_values($frame->bodies);

    expect($rows)->toHaveCount(count($bodies));
    foreach ($rows as $i => $row) {
        $e = $bodies[$i]->ecliptic;
        [$lon, $lat, $dist, $lonSpeed, $latSpeed, $distSpeed] = $row['values'];
        $distDelta = max(1e-9, abs($dist) * 1e-9);

        expect($e->longitude)->toEqualWithDelta($lon, 1e-7, $row['name'].' longitude')
            ->and($e->latitude)->toEqualWithDelta($lat, 1e-7, $row['name'].' latitude')
            ->and($e->distance)->toEqualWithDelta($dist, $distDelta, $row['name'].' distance')
            ->and($e->longitudeSpeed)->toEqualWithDelta($lonSpeed, 1e-7, $row['name'].' longitude speed')
            ->and($e->latitudeSpeed)->toEqualWithDelta($latSpeed, 1e-7, $row['name'].' latitude speed')
            ->and($e->distanceSpeed)->toEqualWithDelta($distSpeed, 1e-9, $row['name'].' distance speed');
    }
}

it('computes the default bodies as apparent positions like swetest', function () {
    $frame = positionsOracleFrame();

    expect(array_keys($frame->bodies))->toBe(['sun', 'moon', 'mercury', 'venus', 'mars', 'jupiter', 'saturn', 'uranus', 'neptune', 'pluto', 'mean_node', 'true_node', 'mean_apog'])
        ->and($frame->context->ephemeris)->toBe(EphemerisKind::SWISS);
    expectEclipticLikeOracle($frame, ['p0123456789mtA']);
});

it('computes Proserpina like swetest -pz -xz18', function () {
    expectEclipticLikeOracle(positionsOracleFrame([BodyRef::planet(PlanetBody::PROSERPINA)]), ['pz', 'xz18']);
});

it('computes true positions without nutation like swetest -true -nonut', function () {
    $frame = positionsOracleFrame(options: new CalculationOptions(truePositions: true, noNutation: true));

    expectEclipticLikeOracle($frame, ['p0123456789mtA', 'true', 'nonut']);
});

it('computes fixed stars, asteroids and planetary moons like swetest', function (BodyRef $body, array $args) {
    expectEclipticLikeOracle(positionsOracleFrame([$body]), $args);
})->with([
    'Spica' => [BodyRef::star('Spica'), ['pf', 'xfSpica']],
    'Eros' => [BodyRef::asteroid(433), ['ps', 'xs433']],
    'Io' => [BodyRef::planetaryMoon(9501), ['pv', 'xv9501']],
]);

it('computes positions for other observers and the sidereal zodiac like swetest', function (ObserverPosition $observer, ?Sidereal $sidereal, array $args) {
    $bodies = [BodyRef::planet(PlanetBody::MOON), BodyRef::planet(PlanetBody::MARS)];
    $frame = positionsOracleFrame($bodies, location: new GeoPosition(52.0, 21.0, 100.0), observer: $observer, sidereal: $sidereal);

    expectEclipticLikeOracle($frame, array_merge(['p14'], $args));
})->with([
    'sidereal topocentric' => [ObserverPosition::TOPOCENTRIC, Sidereal::LAHIRI, ['sid1', 'topo21,52,100']],
    'heliocentric' => [ObserverPosition::HELIOCENTRIC, null, ['hel']],
    'barycentric' => [ObserverPosition::BARYCENTRIC, null, ['bary']],
]);

it('fills obliquity and nutation like swetest -po and -pn', function (array $options, array $args) {
    $o = positionsOracleFrame(options: new CalculationOptions(...$options))->obliquity;
    $obl = SwetestOracle::positions(array_merge(['b1.1.2024', 'ut12', 'head'], ['po', 'fPlb'], $args))[0]['values'];
    $nut = SwetestOracle::positions(array_merge(['b1.1.2024', 'ut12', 'head'], ['pn', 'fPlb'], $args))[0]['values'];

    expect($o->true)->toEqualWithDelta($obl[0], 1e-7)
        ->and($o->mean)->toEqualWithDelta($obl[1], 1e-7)
        ->and($o->nutationLongitude)->toEqualWithDelta($nut[0], 1e-7)
        ->and($o->nutationObliquity)->toEqualWithDelta($nut[1], 1e-7);
})->with([
    'apparent' => [[], []],
    'no nutation' => [['noNutation' => true], ['nonut']],
]);

it('fills delta T in seconds like swetest -pq', function () {
    $frame = positionsOracleFrame();
    $deltaT = SwetestOracle::positions(array_merge(['b1.1.2024', 'ut12', 'head'], ['pq', 'fPl']))[0]['values'][0];

    expect($frame->deltaT)->toEqualWithDelta($deltaT, 1e-7)
        ->and($frame->julianDayUt)->toBe(2460311.0)
        ->and($frame->julianDayEt)->toEqualWithDelta(2460311.0 + $frame->deltaT / 86400.0, 1e-12);
});

it('fills the local sidereal time in hours like swetest -px', function () {
    $frame = positionsOracleFrame(location: new GeoPosition(52.0, 21.0));
    $degrees = SwetestOracle::positions(array_merge(['b1.1.2024', 'ut12', 'head'], ['px', 'fPl', 'geopos21,52,0']))[0]['values'][0];

    expect($frame->siderealTime * 15.0)->toEqualWithDelta($degrees, 1e-7)
        ->and(positionsOracleFrame()->siderealTime)->toBeNull();
});

it('normalises the local sidereal time to [0, 24) hours', function () {
    // Greenwich sidereal time 20.11 h: + 120° east passes 24 h, -179° west stays positive
    $east = positionsOracleFrame(location: new GeoPosition(0.0, 120.0))->siderealTime;
    $west = positionsOracleFrame(location: new GeoPosition(0.0, -179.0))->siderealTime;
    $eastOracle = SwetestOracle::positions(array_merge(['b1.1.2024', 'ut12', 'head'], ['px', 'fPl', 'geopos120,0,0']))[0]['values'][0];

    expect($east)->toBeGreaterThanOrEqual(0.0)->toBeLessThan(24.0)
        ->and($east * 15.0)->toEqualWithDelta($eastOracle, 1e-7)
        ->and($west)->toBeGreaterThanOrEqual(0.0)->toBeLessThan(24.0);
});

it('fills the equation of time in seconds like swetest -py', function () {
    $seconds = SwetestOracle::positions(array_merge(['b1.1.2024', 'ut12', 'head'], ['py', 'fPl']))[0]['values'][0];

    expect(positionsOracleFrame()->equationOfTime)->toEqualWithDelta($seconds, 1e-7);
});
