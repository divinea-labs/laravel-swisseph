<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\EclipseCollection;
use DivineaLabs\Swisseph\Enums\Centrality;
use DivineaLabs\Swisseph\Enums\EclipseType;
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Eclipses\EclipsesBuilder;
use DivineaLabs\Swisseph\Tests\Support\SwetestOracle;

/*
 * Eclipses from the library against swetest -solecl / -lunecl (same pin): every case of the 0.x
 * parity datasets (FfiEclipsesParityTest, deleted) the 1.0 builder accepts. Within what swetest
 * prints: times 0.1 s (the maximum through its Julian day), magnitudes 5e-5 (4 decimals), core
 * shadow width 1e-6 km, places of maximum 0.5" (rounded to the second), durations 0.01 s, ΔT
 * 0.05 s; types, centrality and saros exact.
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

/** Places as latitude, longitude, elevation. */
const ECLIPSE_ORACLE_PLACES = [
    'Warsaw' => [52.2297, 21.0122, 100.0],
    'Quito' => [-0.1807, -78.4678, 2850.0],
    'Cape Town' => [-33.9249, 18.4241, 0.0],
    'Sydney' => [-33.8688, 151.2093, 0.0],
    'Dallas' => [32.7767, -96.797, 150.0],
    'Longyearbyen' => [78.2232, 15.6267, 0.0],
    'McMurdo' => [-77.8419, 166.6863, 0.0],
];

/** swetest's flag for each filter method. */
const ECLIPSE_ORACLE_FILTERS = [
    'onlyTotal' => 'total', 'onlyPartial' => 'partial', 'onlyAnnular' => 'annular', 'onlyHybrid' => 'anntot',
    'onlyPenumbral' => 'penumbral', 'onlyCentral' => 'central', 'onlyNonCentral' => 'noncentral',
];

/**
 * One case: the builder and the swetest arguments of the same search.
 *
 * @param  'solar'|'lunar'  $kind
 * @param  ?array{0: float, 1: float, 2: float}  $local
 * @param  list<string>  $filters
 * @return array{builder: EclipsesBuilder, args: list<string>, epheDir: ?string, local: bool, kind: string}
 */
function eclipseOracleCase(string $kind, string|Carbon $from = '2024-01-01', ?array $local = null, int $count = 1, bool $backward = false, array $filters = [], ?CalculationOptions $options = null, string $swetestEphemeris = '', ?string $epheDir = null): array
{
    if ($epheDir !== null) {
        config()->set('swisseph.ephemeris_dir', $epheDir);
    }
    $start = is_string($from) ? Carbon::parse($from, 'UTC') : $from;

    $builder = app(EclipsesBuilder::class)->{$kind}()->from($start)->count($count);
    $args = [$kind === 'solar' ? 'solecl' : 'lunecl'];
    if ($local !== null) {
        [$lat, $lon, $elev] = $local;
        $builder->local($lat, $lon, $elev);
        array_push($args, 'local', "geopos{$lon},{$lat},{$elev}");
    }
    array_push($args, 'b'.SwetestOracle::dateArgument($start), "n{$count}");
    if ($backward) {
        $builder->backward();
        $args[] = 'bwd';
    }
    foreach ($filters as $filter) {
        $builder->{$filter}();
        $args[] = ECLIPSE_ORACLE_FILTERS[$filter];
    }
    if ($options !== null) {
        $builder->options($options);
    }
    if ($swetestEphemeris !== '') {
        $args[] = $swetestEphemeris;
    }

    return ['builder' => $builder, 'args' => $args, 'epheDir' => $epheDir, 'local' => $local !== null, 'kind' => $kind];
}

/** A case whose fallback is the point: the JPL file is missing, or the date lies outside the CI subset. */
function eclipseOracleFallbackCase(array $case, bool $falls = true): array
{
    if ($falls) {
        allowEphemerisFallback();
    }

    return $case;
}

dataset('eclipse oracle cases', function () {
    $cases = [];

    // Solar global: counts, backward, every filter and the combinations the library matches.
    $cases['solar global'] = [fn () => eclipseOracleCase('solar')];
    $cases['solar global 10'] = [fn () => eclipseOracleCase('solar', '2000-01-01', count: 10)];
    $cases['solar global backward 5'] = [fn () => eclipseOracleCase('solar', count: 5, backward: true)];
    foreach (['onlyTotal', 'onlyPartial', 'onlyAnnular', 'onlyHybrid'] as $filter) {
        $cases["solar global {$filter}"] = [fn () => eclipseOracleCase('solar', '1990-01-01', count: 4, filters: [$filter])];
        $cases["solar global {$filter} backward"] = [fn () => eclipseOracleCase('solar', '2030-01-01', count: 3, backward: true, filters: [$filter])];
    }
    $cases['solar global total+central'] = [fn () => eclipseOracleCase('solar', count: 3, filters: ['onlyTotal', 'onlyCentral'])];
    $cases['solar global annular+noncentral'] = [fn () => eclipseOracleCase('solar', '1900-01-01', count: 2, filters: ['onlyAnnular', 'onlyNonCentral'])];
    $cases['solar global total+noncentral'] = [fn () => eclipseOracleCase('solar', count: 2, filters: ['onlyTotal', 'onlyNonCentral'])];
    $cases['solar global hybrid+central'] = [fn () => eclipseOracleCase('solar', count: 2, filters: ['onlyHybrid', 'onlyCentral'])];
    $cases['solar global total+annular+central'] = [fn () => eclipseOracleCase('solar', count: 3, filters: ['onlyTotal', 'onlyAnnular', 'onlyCentral'])];

    // Solar local: places incl. high latitudes and the southern hemisphere, filters, backward.
    foreach (ECLIPSE_ORACLE_PLACES as $place => $at) {
        $cases["solar local {$place}"] = [fn () => eclipseOracleCase('solar', local: $at, count: 3)];
    }
    $cases['solar local backward'] = [fn () => eclipseOracleCase('solar', local: [52.2297, 21.0122, 0.0], count: 3, backward: true)];
    $cases['solar local onlyTotal Dallas'] = [fn () => eclipseOracleCase('solar', local: [32.7767, -96.797, 0.0], filters: ['onlyTotal'])];
    $cases['solar local onlyAnnular Sydney'] = [fn () => eclipseOracleCase('solar', local: [-33.8688, 151.2093, 0.0], count: 2, filters: ['onlyAnnular'])];
    $cases['solar local onlyPartial backward'] = [fn () => eclipseOracleCase('solar', local: [-33.9249, 18.4241, 0.0], count: 2, backward: true, filters: ['onlyPartial'])];
    $cases['solar local total+hybrid'] = [fn () => eclipseOracleCase('solar', local: [32.7767, -96.797, 0.0], filters: ['onlyTotal', 'onlyHybrid'])];

    // Lunar global.
    $cases['lunar global'] = [fn () => eclipseOracleCase('lunar')];
    $cases['lunar global 10'] = [fn () => eclipseOracleCase('lunar', '2000-01-01', count: 10)];
    $cases['lunar global backward 4'] = [fn () => eclipseOracleCase('lunar', count: 4, backward: true)];
    foreach (['onlyTotal', 'onlyPartial', 'onlyPenumbral'] as $filter) {
        $cases["lunar global {$filter}"] = [fn () => eclipseOracleCase('lunar', '1990-01-01', count: 3, filters: [$filter])];
        $cases["lunar global {$filter} backward"] = [fn () => eclipseOracleCase('lunar', count: 2, backward: true, filters: [$filter])];
    }
    $cases['lunar global total+partial'] = [fn () => eclipseOracleCase('lunar', count: 3, filters: ['onlyTotal', 'onlyPartial'])];

    // Dates: before the Gregorian reform, BCE, far future; ephemerides.
    foreach ([[1582, 10, 1], [1200, 6, 15], [-500, 3, 15], [2800, 1, 1], [5000, 1, 1]] as [$y, $m, $d]) {
        $date = fn () => Carbon::create($y, $m, $d, 0, 0, 0, 'UTC');
        $cases["solar global {$y}"] = [fn () => eclipseOracleCase('solar', $date(), count: 2)];
        $cases["solar local {$y}"] = [fn () => eclipseOracleCase('solar', $date(), local: [52.2297, 21.0122, 0.0], count: 2)];
        $cases["lunar global {$y}"] = [fn () => eclipseOracleCase('lunar', $date(), count: 2)];
    }
    $cases['Moshier solar'] = [fn () => eclipseOracleCase('solar', count: 2, options: new CalculationOptions(EphemerisKind::MOSHIER), swetestEphemeris: 'emos')];
    $cases['Moshier lunar'] = [fn () => eclipseOracleCase('lunar', count: 2, options: new CalculationOptions(EphemerisKind::MOSHIER), swetestEphemeris: 'emos')];
    $cases['Moshier solar local'] = [fn () => eclipseOracleCase('solar', local: [52.2297, 21.0122, 0.0], count: 2, options: new CalculationOptions(EphemerisKind::MOSHIER), swetestEphemeris: 'emos')];
    // only the ephemeris applies: true positions and no nutation change nothing (swetest ignores them too)
    $cases['options that do not apply'] = [fn () => eclipseOracleCase('lunar', count: 2, options: new CalculationOptions(truePositions: true, noNutation: true))];
    $cases['JPL (file missing)'] = [fn () => eclipseOracleFallbackCase(eclipseOracleCase('solar', options: new CalculationOptions(EphemerisKind::JPL), swetestEphemeris: 'ejpl'))];

    // CI ephemeris subset: outside 1800–2400 both fall back to Moshier.
    foreach (['1700-01-01', '2500-01-01', '2024-01-01'] as $date) {
        $cases["CI subset solar global {$date}"] = [fn () => eclipseOracleFallbackCase(eclipseOracleCase('solar', $date, count: 2, epheDir: ciEpheSubset()), $date !== '2024-01-01')];
        $cases["CI subset solar local {$date}"] = [fn () => eclipseOracleFallbackCase(eclipseOracleCase('solar', $date, local: [52.0, 21.0, 0.0], count: 2, epheDir: ciEpheSubset()), $date !== '2024-01-01')];
        $cases["CI subset lunar global {$date}"] = [fn () => eclipseOracleFallbackCase(eclipseOracleCase('lunar', $date, count: 2, epheDir: ciEpheSubset()), $date !== '2024-01-01')];
    }

    return $cases;
});

function eclipseOracleType(string $word): EclipseType
{
    return match ($word) {
        'total' => EclipseType::TOTAL,
        'annular' => EclipseType::ANNULAR,
        'ann-tot' => EclipseType::HYBRID,
        'partial' => EclipseType::PARTIAL,
        'penumb.' => EclipseType::PENUMBRAL,
    };
}

/** @param list<array<string, mixed>> $expected SwetestOracle::eclipseEvents() */
function expectEclipsesAsOracle(EclipseCollection $actual, array $expected, string $kind, bool $local): void
{
    expect($actual->count())->toBe(count($expected));
    foreach ($actual->all() as $i => $event) {
        $oracle = $expected[$i];
        $label = "event {$i} ({$oracle['jd']})";
        expect($event->type)->toBe(eclipseOracleType($oracle['type']), $label)
            ->and($event->maxAt->timezoneName)->toBe('UTC')
            ->and(SwetestOracle::secondsToJulianDay($event->maxAt, $oracle['jd']))->toBeLessThanOrEqual(0.1, $label)
            ->and(abs($event->julianDay - $oracle['jd']) * 86400)->toBeLessThanOrEqual(0.1, $label)
            ->and($event->saros->series)->toBe($oracle['saros'][0], $label)
            ->and($event->saros->member)->toBe($oracle['saros'][1], $label)
            ->and($event->deltaT)->toEqualWithDelta($oracle['deltaT'], 0.05 + 1e-9);

        $magnitudes = [$event->magnitudes->primary, $event->magnitudes->secondary];
        if ($event->magnitudes->tertiary !== null) {
            $magnitudes[] = $event->magnitudes->tertiary;
        }
        expect($magnitudes)->toHaveCount(count($oracle['magnitudes']));
        foreach ($oracle['magnitudes'] as $j => $magnitude) {
            expect($magnitudes[$j])->toEqualWithDelta($magnitude, 5e-5 + 1e-9, "{$label} magnitude {$j}");
        }

        $c = $event->contacts;
        $contacts = $kind === 'lunar'
            ? [$c->penumbralStart, $c->partialStart, $c->centralStart, $c->centralEnd, $c->partialEnd, $c->penumbralEnd]
            : [$c->partialStart, $c->centralStart, $c->centralEnd, $c->partialEnd];
        if ($kind === 'solar') {
            expect($c->penumbralStart)->toBeNull()->and($c->penumbralEnd)->toBeNull();
        }
        expect($oracle['contacts'])->toHaveCount(count($contacts));
        foreach ($contacts as $j => $contact) {
            $gap = SwetestOracle::secondsToJulianDay($contact, $oracle['contacts'][$j]);
            expect($gap)->not->toBeNull("{$label} contact {$j}")
                ->and($gap)->toBeLessThanOrEqual(0.1, "{$label} contact {$j}");
        }

        if ($kind === 'solar' && ! $local) {
            expect($event->centrality)->toBe($oracle['nonCentral'] || $oracle['type'] === 'partial' ? Centrality::NON_CENTRAL : Centrality::CENTRAL, $label)
                ->and($event->coreShadowKm)->toEqualWithDelta($oracle['coreShadowKm'], 1e-6);
        } else {
            expect($event->centrality)->toBeNull()->and($event->coreShadowKm)->toBeNull();
        }

        if ($local) {
            expect($event->location)->toBeNull();
        } else {
            expect($event->location?->longitude)->toEqualWithDelta($oracle['location'][0], 0.5 / 3600 + 1e-9, "{$label} longitude")
                ->and($event->location?->latitude)->toEqualWithDelta($oracle['location'][1], 0.5 / 3600 + 1e-9, "{$label} latitude");
        }

        if ($kind === 'lunar' || $oracle['duration'] === null) {
            expect($event->duration)->toBeNull($label);
        } else {
            expect($event->duration)->toEqualWithDelta($oracle['duration'], 0.01, "{$label} duration");
        }
    }
}

it('finds the eclipses swetest finds, with the same values', function (Closure $case) {
    $c = $case();
    $expected = SwetestOracle::eclipseEvents($c['args'], $c['epheDir']);

    expectEclipsesAsOracle($c['builder']->get(), $expected, $c['kind'], $c['local']);
})->with('eclipse oracle cases');
