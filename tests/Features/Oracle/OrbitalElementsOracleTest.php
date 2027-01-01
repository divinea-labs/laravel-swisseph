<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\OrbitalElements\OrbitalElementsBuilder;
use DivineaLabs\Swisseph\Tests\Support\SwetestOracle;

/*
 * Orbital elements against swetest -orbel -ut (same pin): every body and date of the 0.x parity
 * dataset (FfiHeliacalOrbitalParityTest, deleted) the library computes elements for. swetest
 * prints six decimals.
 */

beforeEach(function () {
    requireNativeLibrary();
    if (! is_file(nativeSwetestPath())) {
        $this->markTestSkipped('swetest not found at '.nativeSwetestPath().' (run native/build.sh --with-swetest)');
    }
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

/** The bodies swe_get_orbital_elements() computes elements of (not the Sun, nodes, apsides). */
function orbitalOracleBodies(): array
{
    $rejected = [
        PlanetBody::SUN, PlanetBody::ECL_NUT, PlanetBody::NPLANETS, PlanetBody::MEAN_NODE, PlanetBody::TRUE_NODE,
        PlanetBody::MEAN_APOG, PlanetBody::OSCU_APOG, PlanetBody::INTP_APOG, PlanetBody::INTP_PERG,
        PlanetBody::PROSERPINA, // swetest has no letter for it; PositionsOracleTest compares its position
    ];

    return array_values(array_filter(PlanetBody::cases(), fn (PlanetBody $b) => ! in_array($b, $rejected, true)));
}

dataset('orbital element cases', function () {
    $cases = [];
    foreach (orbitalOracleBodies() as $body) {
        $cases["body {$body->name}"] = [$body, '2026-12-19 00:00:00', EphemerisKind::SWISS];
    }
    foreach (['1582-10-01', '1200-06-15', '-0500-03-15', '2400-07-01', '2999-12-25'] as $date) {
        $cases["date {$date} Mars"] = [PlanetBody::MARS, "{$date} 00:00:00", EphemerisKind::SWISS];
        $cases["date {$date} Moon"] = [PlanetBody::MOON, "{$date} 00:00:00", EphemerisKind::SWISS];
    }
    $cases['time of day'] = [PlanetBody::MOON, '2026-12-19 17:45:12', EphemerisKind::SWISS];
    $cases['Moshier'] = [PlanetBody::JUPITER, '2026-12-19 00:00:00', EphemerisKind::MOSHIER];
    $cases['JPL (file missing)'] = [PlanetBody::SATURN, '2026-12-19 00:00:00', EphemerisKind::JPL];

    return $cases;
});

it('computes the orbital elements swetest -orbel prints', function (PlanetBody $body, string $start, EphemerisKind $ephemeris) {
    if ($ephemeris === EphemerisKind::JPL) {
        allowEphemerisFallback(); // the JPL file is missing on purpose
    }
    $at = Carbon::parse($start, 'UTC');
    $expected = SwetestOracle::orbitalElements([
        SwetestOracle::bodyArgument($body),
        'b'.SwetestOracle::dateArgument($at),
        'ut'.$at->format('H:i:s'),
        ...match ($ephemeris) {
            EphemerisKind::SWISS => [],
            EphemerisKind::MOSHIER => ['emos'],
            EphemerisKind::JPL => ['ejpl'],
        },
    ]);
    expect($expected['error'])->toBeNull();
    $e = $expected['elements'];

    $actual = app(OrbitalElementsBuilder::class)->forBody($body)->from($at)->options(new CalculationOptions($ephemeris))->get();

    $delta = 5e-7 + 1e-9; // six printed decimals
    expect($actual->body)->toBe($body)
        ->and($actual->semiAxis)->toEqualWithDelta($e['semiaxis'], $delta)
        ->and($actual->eccentricity)->toEqualWithDelta($e['eccentricity'], $delta)
        ->and($actual->inclination)->toEqualWithDelta($e['inclination'], $delta)
        ->and($actual->ascendingNode)->toEqualWithDelta($e['asc. node'], $delta)
        ->and($actual->argPericenter)->toEqualWithDelta($e['arg. pericenter'], $delta)
        ->and($actual->pericenter)->toEqualWithDelta($e['pericenter'], $delta)
        ->and($actual->meanLongitude)->toEqualWithDelta($e['mean longitude'], $delta)
        ->and($actual->meanAnomaly)->toEqualWithDelta($e['mean anomaly'], $delta)
        ->and($actual->eccentricAnomaly)->toEqualWithDelta($e['ecc. anomaly'], $delta)
        ->and($actual->trueAnomaly)->toEqualWithDelta($e['true anomaly'], $delta)
        ->and($actual->timePericenterJd)->toEqualWithDelta($e['time pericenter'], $delta)
        ->and($actual->distPericenter)->toEqualWithDelta($e['dist. pericenter'], $delta)
        ->and($actual->distApocenter)->toEqualWithDelta($e['dist. apocenter'], $delta)
        ->and($actual->meanDailyMotion)->toEqualWithDelta($e['mean daily motion'], $delta)
        ->and($actual->siderealPeriodYears)->toEqualWithDelta($e['sid. period (y)'], $delta)
        ->and($actual->tropicalPeriodYears)->toEqualWithDelta($e['trop. period (y)'], $delta)
        ->and($actual->synodicCycleDays)->toEqualWithDelta($e['synodic cycle (d)'], $delta);
})->with('orbital element cases');
