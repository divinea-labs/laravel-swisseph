<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\AstroTimeFrame;
use DivineaLabs\Swisseph\Data\Frame\BodyRef;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\GauquelinMethod;
use DivineaLabs\Swisseph\Enums\NodesMethod;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Section;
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

/** @param array<string, mixed> $request named PositionsRequest arguments beyond at */
function phenomenaOracleFrame(array $request): AstroTimeFrame
{
    return app(PositionsService::class)->frame(new PositionsRequest(...[
        'at' => Carbon::parse('2024-01-01 12:00', 'UTC'),
        ...$request,
    ]));
}

it('computes phase angle, phase, elongation, apparent diameter and magnitude like swetest -f+-*/=', function (array $request, array $args) {
    $bodies = [PlanetBody::MOON, PlanetBody::VENUS, PlanetBody::MARS];
    $frame = phenomenaOracleFrame(['bodies' => array_map(BodyRef::planet(...), $bodies), 'sections' => [Section::PHENOMENA], ...$request]);
    $rows = SwetestOracle::phenomena(array_merge(['b1.1.2024', 'ut12', 'head', 'p134'], $args));

    expect($rows)->toHaveCount(3);
    foreach ($bodies as $i => $body) {
        [$name, $v] = [$rows[$i]['name'], $rows[$i]['values']];
        $p = $frame->body($body)->phenomena;
        // the angles are printed to 0.0001" (3e-8°), the magnitude to 0.001
        expect($p)->not->toBeNull()
            ->and($p->phaseAngle)->toEqualWithDelta($v[0], 1e-7, "{$name} phase angle")
            ->and($p->phase)->toEqualWithDelta($v[1], 1e-9, "{$name} phase")
            ->and($p->elongation)->toEqualWithDelta($v[2], 1e-7, "{$name} elongation")
            ->and($p->apparentDiameter)->toEqualWithDelta($v[3], 1e-7, "{$name} apparent diameter")
            ->and($p->magnitude)->toEqualWithDelta($v[4], 5.1e-4, "{$name} magnitude");
    }
})->with([
    'geocentric' => [[], []],
    'topocentric' => [
        ['observer' => ObserverPosition::TOPOCENTRIC, 'location' => new GeoPosition(52.2297, 21.0122, 100.0)],
        ['topo21.0122,52.2297,100'],
    ],
]);

it('computes the nodes and apsides of Mars like swetest -fnf and -fNF', function (NodesMethod $method, string $format, array $request, array $args) {
    $frame = phenomenaOracleFrame([
        'bodies' => [BodyRef::planet(PlanetBody::MARS)],
        'sections' => [Section::NODES],
        'nodesMethod' => $method,
        ...$request,
    ]);
    // nodAsc, nodDesc, peri, apo, focus: longitudes; "s" (a speed column) makes swetest compute with
    // SEFLG_SPEED as the frame does, which moves the nodes and apsides by their light-time motion
    $rows = SwetestOracle::positions(array_merge(['b1.1.2024', 'ut12', 'head', 'p4', "fP{$format}s"], $args));
    $nodes = $frame->body(PlanetBody::MARS)->nodes;

    expect($rows)->toHaveCount(1)
        ->and($nodes)->not->toBeNull()
        ->and($nodes->ascending->longitude)->toEqualWithDelta($rows[0]['values'][0], 1e-7)
        ->and($nodes->descending->longitude)->toEqualWithDelta($rows[0]['values'][1], 1e-7)
        ->and($nodes->perihelion->longitude)->toEqualWithDelta($rows[0]['values'][2], 1e-7)
        ->and($nodes->aphelion->longitude)->toEqualWithDelta($rows[0]['values'][3], 1e-7);
})->with([
    'mean' => [NodesMethod::MEAN, 'nf'],
    'osculating' => [NodesMethod::OSCULATING, 'NF'],
])->with([
    'geocentric' => [[], []],
    'heliocentric' => [['observer' => ObserverPosition::HELIOCENTRIC], ['hel']],
]);

it('computes Gauquelin sectors like swetest -house…,G -hsyG<method> -fj', function (GauquelinMethod $method) {
    $bodies = [BodyRef::planet(PlanetBody::SUN), BodyRef::planet(PlanetBody::MOON), BodyRef::planet(PlanetBody::MARS),
        BodyRef::planet(PlanetBody::JUPITER), BodyRef::star('Sirius')];
    $frame = phenomenaOracleFrame([
        'bodies' => $bodies,
        // swetest -house takes no elevation: 0 m; swetest calls swe_gauquelin_sector with pressure and
        // temperature 0 (no option sets them): the library then refracts at 1013.25 hPa (sea level), 0 °C
        'location' => new GeoPosition(52.2297, 21.0122, 0.0),
        'atmosphere' => ['pressure' => 1013.25, 'temperature' => 0.0],
        'sections' => [Section::GAUQUELIN],
        'gauquelinMethod' => $method,
    ]);
    $rows = SwetestOracle::positions(['b1.1.2024', 'ut12', 'head', 'p0145f', 'xfSirius', 'fPj', 'house21.0122,52.2297,G', "hsyG{$method->value}"]);

    expect($rows)->toHaveCount(count($bodies));
    foreach ($bodies as $i => $body) {
        $sector = $frame->bodies[$body->key()]->gauquelinSector;
        expect($sector)->toEqualWithDelta($rows[$i]['values'][0], 1e-7, "{$rows[$i]['name']} sector")
            ->toBeGreaterThanOrEqual(1.0)->toBeLessThan(37.0);
    }
})->with(GauquelinMethod::cases());
