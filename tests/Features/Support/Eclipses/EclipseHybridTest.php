<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Enums\Centrality;
use DivineaLabs\Swisseph\Facades\Swisseph;

/*
 * Hybrid (annular-total) global solar eclipses: 0.x's text parser once dropped them (swetest
 * prints "ann-tot").
 */

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
});

it('returns hybrid solar eclipses', function () {
    $events = Swisseph::eclipses()->solar()->onlyHybrid()->from('2020-01-01')->count(2)->get()->all();

    expect(array_map(fn ($e) => $e->maxAt->format('Y-m-d').' '.$e->type->value, $events))
        ->toBe(['2023-04-20 hybrid', '2031-11-14 hybrid'])
        ->and($events[0]->centrality)->toBe(Centrality::CENTRAL);
});
