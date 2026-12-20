<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Enums\Centrality;
use DivineaLabs\Swisseph\Enums\EclipseType;
use DivineaLabs\Swisseph\Facades\Swisseph;

/*
 * Non-central total and annular global solar eclipses (the axis of the Moon's shadow misses the
 * Earth): 0.x's text parser once dropped them.
 */

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
});

it('returns non-central total and annular eclipses with their centrality', function () {
    $total = Swisseph::eclipses()->solar()->onlyTotal()->onlyNonCentral()->from('2024-01-01')->count(1)->get()->all();
    $annular = Swisseph::eclipses()->solar()->onlyAnnular()->onlyNonCentral()->from('2024-01-01')->count(1)->get()->all();

    expect($total)->toHaveCount(1)
        ->and($total[0]->maxAt->format('Y-m-d H:i:s'))->toBe('2043-04-09 18:56:34')
        ->and($total[0]->type)->toBe(EclipseType::TOTAL)
        ->and($total[0]->centrality)->toBe(Centrality::NON_CENTRAL)
        ->and($total[0]->coreShadowKm)->toEqualWithDelta(-139.888372, 1e-6)
        ->and($total[0]->magnitudes->primary)->toEqualWithDelta(1.0418, 5e-5)
        ->and($annular[0]->maxAt->format('Y-m-d'))->toBe('2043-10-03')
        ->and($annular[0]->centrality)->toBe(Centrality::NON_CENTRAL);
});

it('marks central and partial global eclipses, and leaves local ones unmarked', function () {
    $global = Swisseph::eclipses()->solar()->from('2024-01-01')->count(3)->get()->all();
    $local = Swisseph::eclipses()->solar()->local(52.0, 21.0)->from('2024-01-01')->count(1)->get()->all();

    expect(array_map(fn ($e) => $e->centrality, $global))->toBe([Centrality::CENTRAL, Centrality::CENTRAL, Centrality::NON_CENTRAL])
        ->and($local[0]->centrality)->toBeNull();
});
