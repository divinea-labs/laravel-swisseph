<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Exceptions\CalculationTimedOutException;
use DivineaLabs\Swisseph\Facades\Swisseph;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
});

/** Each run below takes tens of milliseconds, so a 1 ms timeout always expires between two library calls. */
dataset('long runs', [
    'positions series' => [fn () => Swisseph::positions()->at('2000-01-01 12:00:00')->series(3000, 1.0)->getSeries()],
    'heliacal events' => [fn () => Swisseph::heliacal()->location(40.7484, -73.9857, 10.0)->from('2026-01-01')->forBody(PlanetBody::VENUS)->count(5)->get()],
]);

it('stops a long run once swisseph.timeout has passed', function (Closure $run) {
    config()->set('swisseph.timeout', 0.001);

    expect($run)->toThrow(CalculationTimedOutException::class, 'swisseph.timeout');
})->with('long runs');

it('does not bound runs when swisseph.timeout is 0 or null', function (mixed $timeout) {
    config()->set('swisseph.timeout', $timeout);

    $events = Swisseph::heliacal()->location(40.7484, -73.9857, 10.0)->from('2026-01-01')->forBody(PlanetBody::VENUS)->count(2)->get();

    expect($events->count())->toBeGreaterThan(0);
})->with([0, null, '0']);
