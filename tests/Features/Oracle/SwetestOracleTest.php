<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Tests\Support\SwetestOracle;

beforeEach(fn () => requireNativeLibrary());

it('reads a position row', function () {
    $rows = SwetestOracle::positions(['b1.1.2024', 'ut12', 'p0', 'fPl', 'head']);

    expect($rows)->toHaveCount(1)
        ->and($rows[0]['name'])->toBe('Sun')
        ->and($rows[0]['values'])->toHaveCount(1)
        ->and($rows[0]['values'][0])->toEqualWithDelta(280.5484951, 1e-7);
});

it('reads several columns and bodies', function () {
    $rows = SwetestOracle::positions(['b1.1.2024', 'ut12', 'p01', 'fPls', 'head']);

    expect(array_column($rows, 'name'))->toBe(['Sun', 'Moon'])
        ->and($rows[0]['values'])->toHaveCount(2);
});

it('reads house cusps', function () {
    $rows = SwetestOracle::houses(['b1.1.2024', 'ut12', 'house12.5,52.2,P', 'fPl', 'head']);

    expect($rows)->toHaveCount(12)
        ->and($rows[0][0])->toEqualWithDelta(49.9101372, 1e-7)
        ->and($rows[9][0])->toEqualWithDelta(291.4139326, 1e-7);
});

it('reads the phenomena columns with their angles in degrees', function () {
    $rows = SwetestOracle::phenomena(['b1.1.2024', 'ut12', 'p14', 'head']);

    // Moon, 61°16' 7.0674, 0.740351837, 118°35'35.4880, 0°29'30.4152, -10.991m
    expect(array_column($rows, 'name'))->toBe(['Moon', 'Mars'])
        ->and($rows[0]['values'][0])->toEqualWithDelta(61 + 16 / 60 + 7.0674 / 3600, 1e-12)
        ->and($rows[0]['values'][1])->toBe(0.740351837)
        ->and($rows[0]['values'][3])->toEqualWithDelta(29 / 60 + 30.4152 / 3600, 1e-12)
        ->and($rows[0]['values'][4])->toBe(-10.991);
});

it('reads negative swetest angles', function () {
    expect(SwetestOracle::dms("  -0° 0' 3.8587"))->toEqualWithDelta(-3.8587 / 3600, 1e-12)
        ->and(SwetestOracle::dms("115° 1'48.6057"))->toEqualWithDelta(115 + 1 / 60 + 48.6057 / 3600, 1e-12);
});

it('returns trimmed non-empty lines', function () {
    $lines = SwetestOracle::run(['b1.1.2024', 'ut12', 'p0', 'fPl', 'head']);

    expect($lines)->toHaveCount(1)->and($lines[0])->toStartWith('Sun');
});

it('builds a date argument', function () {
    expect(SwetestOracle::dateArgument(Carbon::parse('2024-01-05', 'UTC')))->toBe('05.01.2024')
        ->and(SwetestOracle::dateArgument(Carbon::parse('1500-01-05', 'UTC')))->toBe('05.01.1500greg');
});

it('reads swetest eclipse events', function () {
    $events = SwetestOracle::eclipseEvents(['solecl', 'b1.1.2024', 'n3']);

    expect($events)->toHaveCount(3)
        ->and($events[0]['type'])->toBe('total')
        ->and($events[0]['nonCentral'])->toBeFalse()
        ->and($events[0]['jd'])->toBe(2460409.262040)
        ->and($events[0]['magnitudes'])->toBe([1.0575, 1.0285, 1.1183])
        ->and($events[0]['saros'])->toBe([139, 30])
        ->and($events[0]['coreShadowKm'])->toBe(-189.355755)
        ->and($events[0]['contacts'])->toHaveCount(4)
        ->and(($events[0]['contacts'][0] - 2460408.5) * 86400)->toEqualWithDelta(15 * 3600 + 42 * 60 + 16.8, 1e-4)
        ->and($events[0]['deltaT'])->toBe(69.2)
        ->and($events[0]['location'][0])->toEqualWithDelta(-(104 + 9 / 60 + 14 / 3600), 1e-9)
        ->and($events[0]['location'][1])->toEqualWithDelta(25 + 17 / 60 + 8 / 3600, 1e-9)
        ->and($events[0]['duration'])->toEqualWithDelta(268.03, 1e-9)
        ->and($events[2]['type'])->toBe('partial')
        ->and($events[2]['contacts'][1])->toBeNull()
        ->and($events[2]['contacts'][2])->toBeNull()
        ->and($events[2]['duration'])->toBeNull();
});

it('reads swetest local occultation events with their daylight remark', function () {
    $events = SwetestOracle::eclipseEvents(['occult', 'p4', 'local', 'geopos21,52,0', 'b1.1.2006', 'n1']);

    expect($events)->toHaveCount(1)
        ->and($events[0]['type'])->toBe('total')
        ->and($events[0]['visibility'])->toBe('sunset')
        ->and($events[0]['magnitudes'])->toBe([144.585699])
        ->and($events[0]['saros'])->toBeNull()
        ->and($events[0]['coreShadowKm'])->toBeNull()
        ->and($events[0]['duration'])->toEqualWithDelta(56 * 60 + 29.19, 1e-9)
        ->and($events[0]['contacts'])->toHaveCount(4)
        ->and($events[0]['location'])->toBeNull();
});
