<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\OccultationCollection;
use DivineaLabs\Swisseph\Enums\Centrality;
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Enums\FixedStar;
use DivineaLabs\Swisseph\Enums\OccultationType;
use DivineaLabs\Swisseph\Enums\OccultationVisibility;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Occultations\OccultationsBuilder;
use DivineaLabs\Swisseph\Tests\Support\SwetestOracle;

/*
 * Occultations by the Moon from the library against swetest -occult (same pin): every case of
 * the 0.x parity dataset (FfiEclipsesParityTest, deleted) the 1.0 builder accepts. Within what
 * swetest prints: times 0.1 s, magnitude and core shadow width 1e-6, places of maximum 0.5'
 * (rounded to the minute), durations 0.01 s, ΔT 0.05 s; types, centrality and daylight remarks
 * exact.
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
const OCCULTATION_ORACLE_PLACES = [
    'Warsaw' => [52.2297, 21.0122, 100.0],
    'Quito' => [-0.1807, -78.4678, 2850.0],
    'Cape Town' => [-33.9249, 18.4241, 0.0],
    'Sydney' => [-33.8688, 151.2093, 0.0],
    'Dallas' => [32.7767, -96.797, 150.0],
    'Longyearbyen' => [78.2232, 15.6267, 0.0],
    'McMurdo' => [-77.8419, 166.6863, 0.0],
];

/**
 * @param  ?array{0: float, 1: float, 2: float}  $local  latitude, longitude, elevation
 * @return array{builder: OccultationsBuilder, args: list<string>, epheDir: ?string, local: bool}
 */
function occultationOracleCase(PlanetBody|FixedStar|string $target, string|Carbon $from = '2024-01-01', ?array $local = null, int $count = 1, bool $backward = false, ?CalculationOptions $options = null, string $swetestEphemeris = '', ?string $epheDir = null): array
{
    if ($epheDir !== null) {
        config()->set('swisseph.ephemeris_dir', $epheDir);
    }
    $start = is_string($from) ? Carbon::parse($from, 'UTC') : $from;

    $builder = app(OccultationsBuilder::class)->from($start)->count($count);
    $args = ['occult'];
    if ($target instanceof PlanetBody) {
        $builder->forBody($target);
        $args[] = SwetestOracle::bodyArgument($target);
    } else {
        $builder->forStar($target);
        array_push($args, 'pf', 'xf'.($target instanceof FixedStar ? $target->value : $target));
    }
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
    if ($options !== null) {
        $builder->options($options);
    }
    if ($swetestEphemeris !== '') {
        $args[] = $swetestEphemeris;
    }

    return ['builder' => $builder, 'args' => $args, 'epheDir' => $epheDir, 'local' => $local !== null];
}

dataset('occultation oracle cases', function () {
    $cases = [];

    // Every body the builder accepts (not the Moon, the Earth, the lunar points, nor non-bodies).
    $rejected = [PlanetBody::MOON, PlanetBody::EARTH, PlanetBody::MEAN_NODE, PlanetBody::TRUE_NODE, PlanetBody::MEAN_APOG,
        PlanetBody::OSCU_APOG, PlanetBody::INTP_APOG, PlanetBody::INTP_PERG, PlanetBody::ECL_NUT, PlanetBody::NPLANETS,
        // swetest -occult ignores -xz18, its only way to name Proserpina, and answers with a solar eclipse.
        PlanetBody::PROSERPINA];
    foreach (PlanetBody::cases() as $body) {
        if (! in_array($body, $rejected, true)) {
            $cases["body {$body->name}"] = [fn () => occultationOracleCase($body)];
        }
    }
    // Stars: enum and raw names.
    foreach ([FixedStar::ALDEBARAN, FixedStar::REGULUS, FixedStar::SPICA, FixedStar::ANTARES, FixedStar::ALCYONE, 'Pleione', 'Antares'] as $star) {
        $name = $star instanceof FixedStar ? $star->name : "'{$star}'";
        $cases["star {$name}"] = [fn () => occultationOracleCase($star, count: 2)];
    }
    $cases['Venus 5'] = [fn () => occultationOracleCase(PlanetBody::VENUS, count: 5)];
    $cases['Mars backward 3'] = [fn () => occultationOracleCase(PlanetBody::MARS, count: 3, backward: true)];
    $cases['Regulus backward 3'] = [fn () => occultationOracleCase(FixedStar::REGULUS, count: 3, backward: true)];

    // Local: places, planets and stars, backward.
    foreach (OCCULTATION_ORACLE_PLACES as $place => $at) {
        $cases["local {$place} Spica"] = [fn () => occultationOracleCase(FixedStar::SPICA, local: $at, count: 2)];
        $cases["local {$place} Venus"] = [fn () => occultationOracleCase(PlanetBody::VENUS, local: $at)];
    }
    $cases['local Aldebaran Warsaw 2034'] = [fn () => occultationOracleCase(FixedStar::ALDEBARAN, '2034-01-01', local: [52.2297, 21.0122, 0.0], count: 3)];
    $cases['local Antares Cape Town'] = [fn () => occultationOracleCase(FixedStar::ANTARES, local: [-33.9249, 18.4241, 0.0], count: 3)];
    $cases['local Jupiter 3'] = [fn () => occultationOracleCase(PlanetBody::JUPITER, local: [52.2297, 21.0122, 0.0], count: 3)];
    $cases['local Spica ending by daylight (sunrise)'] = [fn () => occultationOracleCase(FixedStar::SPICA, '2013-10-01', local: [52.0, 21.0, 0.0])];
    $cases['local Mars beginning by daylight (sunset)'] = [fn () => occultationOracleCase(PlanetBody::MARS, '2006-01-01', local: [52.0, 21.0, 0.0])];
    $cases['local Mars by daylight'] = [fn () => occultationOracleCase(PlanetBody::MARS, '2000-01-01', local: [52.0, 21.0, 0.0], count: 6)];
    $cases['local Sun (a solar eclipse)'] = [fn () => occultationOracleCase(PlanetBody::SUN, local: [32.7767, -96.797, 0.0])];
    $cases['local Spica backward'] = [fn () => occultationOracleCase(FixedStar::SPICA, local: [-33.8688, 151.2093, 0.0], count: 2, backward: true)];
    $cases['local raw star name'] = [fn () => occultationOracleCase('aldebaran', '2034-01-01', local: [52.0, 21.0, 0.0])];
    $cases['global Sun'] = [fn () => occultationOracleCase(PlanetBody::SUN, '2023-01-01', count: 3)];

    // Dates and ephemerides.
    foreach ([[1582, 10, 1], [1200, 6, 15], [-500, 3, 15], [2800, 1, 1]] as [$y, $m, $d]) {
        $date = fn () => Carbon::create($y, $m, $d, 0, 0, 0, 'UTC');
        $cases["global Venus {$y}"] = [fn () => occultationOracleCase(PlanetBody::VENUS, $date(), count: 2)];
        $cases["local Regulus {$y}"] = [fn () => occultationOracleCase(FixedStar::REGULUS, $date(), local: [52.0, 21.0, 0.0])];
    }
    $cases['Moshier'] = [fn () => occultationOracleCase(PlanetBody::MARS, count: 2, options: new CalculationOptions(EphemerisKind::MOSHIER), swetestEphemeris: 'emos')];
    $cases['Moshier local'] = [fn () => occultationOracleCase(FixedStar::SPICA, local: [52.0, 21.0, 0.0], options: new CalculationOptions(EphemerisKind::MOSHIER), swetestEphemeris: 'emos')];
    $cases['JPL (file missing)'] = [function () {
        allowEphemerisFallback();

        return occultationOracleCase(PlanetBody::SATURN, options: new CalculationOptions(EphemerisKind::JPL), swetestEphemeris: 'ejpl');
    }];
    foreach (['1700-01-01', '2500-01-01'] as $date) {
        $cases["CI subset global Mars {$date}"] = [function () use ($date) {
            allowEphemerisFallback(); // $date lies outside the CI subset

            return occultationOracleCase(PlanetBody::MARS, $date, count: 2, epheDir: ciEpheSubset());
        }];
        $cases["CI subset local Aldebaran {$date}"] = [function () use ($date) {
            allowEphemerisFallback(); // $date lies outside the CI subset

            return occultationOracleCase(FixedStar::ALDEBARAN, $date, local: [52.0, 21.0, 0.0], epheDir: ciEpheSubset());
        }];
    }

    return $cases;
});

/** @param list<array<string, mixed>> $expected SwetestOracle::eclipseEvents() */
function expectOccultationsAsOracle(OccultationCollection $actual, array $expected, bool $local): void
{
    expect($actual->count())->toBe(count($expected));
    foreach ($actual->all() as $i => $event) {
        $oracle = $expected[$i];
        $label = "event {$i} ({$oracle['jd']})";
        $type = match ($oracle['type']) {
            'total' => OccultationType::TOTAL,
            'annular' => OccultationType::ANNULAR,
            'ann-tot' => OccultationType::HYBRID,
            'partial' => OccultationType::PARTIAL,
        };
        expect($event->type)->toBe($type, $label)
            ->and($event->maxAt->timezoneName)->toBe('UTC')
            ->and(SwetestOracle::secondsToJulianDay($event->maxAt, $oracle['jd']))->toBeLessThanOrEqual(0.1, $label)
            ->and(abs($event->julianDay - $oracle['jd']) * 86400)->toBeLessThanOrEqual(0.1, $label)
            ->and($event->magnitude)->toEqualWithDelta($oracle['magnitudes'][0], 1e-6, $label)
            ->and($event->deltaT)->toEqualWithDelta($oracle['deltaT'], 0.05 + 1e-9)
            ->and($event->visibility)->toBe($oracle['visibility'] === null ? null : OccultationVisibility::from($oracle['visibility']), $label);

        $c = $event->contacts;
        foreach ([$c->exteriorStart, $c->interiorStart, $c->interiorEnd, $c->exteriorEnd] as $j => $contact) {
            $gap = SwetestOracle::secondsToJulianDay($contact, $oracle['contacts'][$j]);
            expect($gap)->not->toBeNull("{$label} contact {$j}")
                ->and($gap)->toBeLessThanOrEqual(0.1, "{$label} contact {$j}");
        }

        if ($local) {
            expect($event->centrality)->toBeNull()
                ->and($event->coreShadowKm)->toBeNull()
                ->and($event->location)->toBeNull();
        } else {
            expect($event->centrality)->toBe($oracle['nonCentral'] || $oracle['type'] === 'partial' ? Centrality::NON_CENTRAL : Centrality::CENTRAL, $label)
                ->and($event->coreShadowKm)->toEqualWithDelta($oracle['coreShadowKm'], 1e-6)
                ->and($event->location?->longitude)->toEqualWithDelta($oracle['location'][0], 0.5 / 60 + 1e-9, "{$label} longitude")
                ->and($event->location?->latitude)->toEqualWithDelta($oracle['location'][1], 0.5 / 60 + 1e-9, "{$label} latitude");
        }

        if ($oracle['duration'] === null) {
            expect($event->duration)->toBeNull($label);
        } else {
            expect($event->duration)->toEqualWithDelta($oracle['duration'], 0.01, "{$label} duration");
        }
    }
}

it('finds the occultations swetest finds, with the same values', function (Closure $case) {
    $c = $case();
    $expected = SwetestOracle::eclipseEvents($c['args'], $c['epheDir']);

    expectOccultationsAsOracle($c['builder']->get(), $expected, $c['local']);
})->with('occultation oracle cases');
