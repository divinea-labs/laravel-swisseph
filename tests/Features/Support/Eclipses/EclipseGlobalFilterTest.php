<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Exceptions\InvalidEclipseFilterException;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Support\Eclipses\EclipsesBuilder;

/*
 * swe_sol_eclipse_when_glob() (swecl.c) keeps an eclipse only when both its type bit and its
 * centrality bit are in the filter. It adds both centralities only to a filter that is exactly
 * one of total / annular / hybrid, and "non-central" only to exactly partial. A partial eclipse is
 * always non-central, a hybrid always central. A filter without a type, or with several types
 * and no centrality, matches nothing: the search would run ~7 s to the end of the ephemeris.
 * Partial+central and hybrid+non-central the library rejects itself.
 */

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
});

function eclipseFilterGlobalSolar(string ...$filters): EclipsesBuilder
{
    $b = Swisseph::eclipses()->solar()->from('2024-01-01');
    foreach ($filters as $f) {
        $b->{$f}();
    }

    return $b;
}

it('rejects global solar filters that can never match, at once', function (array $filters) {
    $start = microtime(true);
    expect(fn () => eclipseFilterGlobalSolar(...$filters)->get())->toThrow(InvalidEclipseFilterException::class, 'never match');
    expect(microtime(true) - $start)->toBeLessThan(1.0);
})->with([
    'central' => [['onlyCentral']],
    'non-central' => [['onlyNonCentral']],
    'total + annular + hybrid' => [['onlyTotal', 'onlyAnnular', 'onlyHybrid']],
    'total + partial' => [['onlyTotal', 'onlyPartial']],
    'partial + hybrid' => [['onlyPartial', 'onlyHybrid']],
    'partial + central' => [['onlyPartial', 'onlyCentral']],
    'hybrid + non-central' => [['onlyHybrid', 'onlyNonCentral']],
    'partial + hybrid + non-central, then central' => [['onlyPartial', 'onlyNonCentral', 'onlyCentral']],
]);

it('accepts every global solar filter the library can match', function (array $filters, string $firstType) {
    $events = eclipseFilterGlobalSolar(...$filters)->count(1)->get()->all();

    expect($events)->toHaveCount(1)
        ->and($events[0]->type->value)->toBe($firstType);
})->with([
    'none' => [[], 'total'],
    'total' => [['onlyTotal'], 'total'],
    'partial' => [['onlyPartial'], 'partial'],
    'annular' => [['onlyAnnular'], 'annular'],
    'hybrid' => [['onlyHybrid'], 'hybrid'],
    'total + central' => [['onlyTotal', 'onlyCentral'], 'total'],
    'total + non-central' => [['onlyTotal', 'onlyNonCentral'], 'total'],
    'annular + central' => [['onlyAnnular', 'onlyCentral'], 'annular'],
    'partial + non-central' => [['onlyPartial', 'onlyNonCentral'], 'partial'],
    'hybrid + central' => [['onlyHybrid', 'onlyCentral'], 'hybrid'],
    'partial + total + central' => [['onlyPartial', 'onlyTotal', 'onlyCentral'], 'total'],
    'total + annular + central' => [['onlyTotal', 'onlyAnnular', 'onlyCentral'], 'total'],
    'total twice' => [['onlyTotal', 'onlyTotal'], 'total'],
    'non-central, then central, + annular' => [['onlyNonCentral', 'onlyCentral', 'onlyAnnular'], 'annular'],
]);
