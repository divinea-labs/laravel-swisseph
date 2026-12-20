<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\AstroTimeFrame;
use DivineaLabs\Swisseph\Data\Frame\BodyPosition;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Section;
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

function housesOracleFrame(HouseSystems $system, GeoPosition $at, ?Sidereal $sidereal = null, array $sections = []): AstroTimeFrame
{
    return app(PositionsService::class)->frame(new PositionsRequest(
        at: Carbon::parse('2024-01-01 12:00', 'UTC'),
        bodies: PositionsRequest::defaultBodies(),
        location: $at,
        sidereal: $sidereal,
        sections: $sections,
        houses: $system,
    ));
}

/** @return list<array{name: string, values: list<float>}> the rows after the Sun row of swetest -house */
function housesOracleRows(string $system, string $geopos, array $extra = []): array
{
    $rows = SwetestOracle::positions(array_merge(['b1.1.2024', 'ut12', 'head', 'p0', 'fPls', "house{$geopos},{$system}"], $extra));

    return array_slice($rows, 1);
}

/**
 * swetest's body rows of -house (bodies, then cusps, then 8 angles) paired with the frame's bodies,
 * checked by count and name (swetest "mean Apogee" for MEAN_APOG).
 *
 * @return list<array{0: array{name: string, values: list<float>}, 1: BodyPosition}>
 */
function housesOracleBodyRows(AstroTimeFrame $frame, array $rows): array
{
    $bodies = array_values($frame->bodies);
    // swetest's row name of each body: the case name, but "mean Apogee" for MEAN_APOG
    $name = static fn (string $case): string => $case === 'MEAN_APOG' ? 'meanapogee' : str_replace('_', '', strtolower($case));
    expect($rows)->toHaveCount(count($bodies) + count($frame->houses->cusps) + 8);

    $pairs = array_map(null, array_slice($rows, 0, count($bodies)), $bodies);
    foreach ($pairs as [$row, $body]) {
        expect(str_replace(' ', '', strtolower($row['name'])))->toBe($name($body->body->name), "swetest {$row['name']} is not {$body->body->name}");
    }

    return $pairs;
}

it('computes cusps, angles and their speeds like swetest for every house system', function (HouseSystems $system) {
    $frame = housesOracleFrame($system, new GeoPosition(52.0, 21.0));
    $rows = housesOracleRows($system->value, '21,52');
    $cusps = array_slice($rows, 0, count($frame->houses->cusps));
    $angles = array_slice($rows, count($frame->houses->cusps));

    expect($frame->houses->requested)->toBe($system)
        ->and($frame->houses->used)->toBe($system)
        ->and($frame->houses->fellBack())->toBeFalse()
        ->and($cusps)->toHaveCount($system === HouseSystems::GAUQUELIN_36_SECTORS ? 36 : 12)
        ->and($angles)->toHaveCount(8);

    foreach ($cusps as $i => $row) {
        expect($row['name'])->toBe(sprintf('house %2d', $i + 1))
            ->and($frame->houses->cusp($i + 1))->toEqualWithDelta($row['values'][0], 1e-7, $row['name'])
            ->and($frame->houses->cuspSpeeds[$i + 1])->toEqualWithDelta($row['values'][1], 1e-6, $row['name'].' speed');
    }

    $a = $frame->houses->angles;
    $actual = [$a->ascendant, $a->mc, $a->armc, $a->vertex, $a->equatorialAscendant, $a->coAscendantKoch, $a->coAscendantMunkasey, $a->polarAscendant];
    foreach ($angles as $i => $row) {
        expect($actual[$i])->toEqualWithDelta($row['values'][0], 1e-7, $row['name'])
            ->and($a->speeds[$i])->toEqualWithDelta($row['values'][1], 1e-6, $row['name'].' speed');
    }
})->with(array_map(fn (HouseSystems $s) => [$s], HouseSystems::cases()));

it('computes the house position of every body like swetest -fj', function (HouseSystems $system) {
    $frame = housesOracleFrame($system, new GeoPosition(52.0, 21.0), sections: [Section::HOUSE_POSITION]);
    $rows = SwetestOracle::positions(['b1.1.2024', 'ut12', 'head', 'p0123456789mtA', 'fPlj', 'house21,52,'.$system->value]);

    foreach (housesOracleBodyRows($frame, $rows) as [$row, $body]) {
        expect($body->housePosition)->toEqualWithDelta($row['values'][1], 1e-7, $row['name'])
            ->and($body->housePosition)->toBeGreaterThanOrEqual(1.0);
    }
})->with([
    'Placidus' => [HouseSystems::PLACIDUS],
    'Koch' => [HouseSystems::KOCH],
    'Whole sign' => [HouseSystems::WHOLE_SIGN],
    'Gauquelin' => [HouseSystems::GAUQUELIN_36_SECTORS],
    'Sunshine' => [HouseSystems::SUNSHINE],
]);

it('reports Porphyry as the system used when a time-based system fails at Tromsø and positions with it', function (HouseSystems $system) {
    $frame = housesOracleFrame($system, new GeoPosition(69.6496, 21.0), sections: [Section::HOUSE_POSITION]);
    $rows = housesOracleRows('O', '21,69.6496');
    $oracle = SwetestOracle::positions(['b1.1.2024', 'ut12', 'head', 'p0', 'fPlj', 'house21,69.6496,O'])[0]['values'][1];

    expect($frame->houses->requested)->toBe($system)
        ->and($frame->houses->used)->toBe(HouseSystems::PORPHYRY)
        ->and($frame->houses->fellBack())->toBeTrue()
        ->and($frame->houses->cusp(1))->toEqualWithDelta($rows[0]['values'][0], 1e-7)
        ->and($frame->body(PlanetBody::SUN)->housePosition)->toEqualWithDelta($oracle, 1e-7);
})->with([
    'Placidus' => [HouseSystems::PLACIDUS],
    'Koch' => [HouseSystems::KOCH],
]);

it('computes sidereal houses like swetest -sid1', function () {
    $frame = housesOracleFrame(HouseSystems::PLACIDUS, new GeoPosition(52.0, 21.0), Sidereal::LAHIRI);
    $rows = housesOracleRows('P', '21,52', ['sid1']);

    foreach (array_slice($rows, 0, 12) as $i => $row) {
        expect($frame->houses->cusp($i + 1))->toEqualWithDelta($row['values'][0], 1e-7);
    }
    expect($frame->houses->angles->ascendant)->toEqualWithDelta($rows[12]['values'][0], 1e-7);
});

it('computes house positions without nutation like swetest -nonut', function () {
    $frame = app(PositionsService::class)->frame(new PositionsRequest(
        at: Carbon::parse('2024-01-01 12:00', 'UTC'),
        bodies: PositionsRequest::defaultBodies(),
        location: new GeoPosition(52.0, 21.0),
        sections: [Section::HOUSE_POSITION],
        houses: HouseSystems::PLACIDUS,
        options: new CalculationOptions(noNutation: true),
    ));
    $rows = SwetestOracle::positions(['b1.1.2024', 'ut12', 'head', 'p0123456789mtA', 'fPlj', 'house21,52,P', 'nonut']);

    foreach (housesOracleBodyRows($frame, $rows) as [$row, $body]) {
        expect($body->housePosition)->toEqualWithDelta($row['values'][1], 1e-7, $row['name']);
    }
});
