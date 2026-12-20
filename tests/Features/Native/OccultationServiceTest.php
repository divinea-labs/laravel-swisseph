<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Exceptions\CalculationFailedException;
use DivineaLabs\Swisseph\Exceptions\UnsupportedEventBodyException;
use DivineaLabs\Swisseph\Native\Events\OccultationService;
use DivineaLabs\Swisseph\Native\Library;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

it('leaves the visibility of a local occultation of the Sun unset (a solar eclipse)', function () {
    $events = app(OccultationService::class)->local(PlanetBody::SUN, 2460310.5, new GeoPosition(32.7767, -96.797), 1);

    expect($events[0]->maxAt->format('Y-m-d'))->toBe('2024-04-08')
        ->and($events[0]->visibility)->toBeNull();
});

it('rejects bodies the Moon cannot occult', function (PlanetBody $body) {
    expect(fn () => app(OccultationService::class)->global($body, 2460310.5, 1))->toThrow(UnsupportedEventBodyException::class)
        ->and(fn () => app(OccultationService::class)->local($body, 2460310.5, new GeoPosition(52.0, 21.0), 1))->toThrow(UnsupportedEventBodyException::class);
})->with([
    PlanetBody::MOON, PlanetBody::EARTH, PlanetBody::MEAN_NODE, PlanetBody::TRUE_NODE, PlanetBody::MEAN_APOG,
    PlanetBody::OSCU_APOG, PlanetBody::INTP_APOG, PlanetBody::INTP_PERG, PlanetBody::ECL_NUT, PlanetBody::NPLANETS,
]);

it('rejects an empty star name and a count below one', function (Closure $call, string $message) {
    expect($call)->toThrow(InvalidArgumentException::class, $message);
})->with([
    'empty star' => [fn () => app(OccultationService::class)->global('  ', 2460310.5, 1), 'star name'],
    'count 0' => [fn () => app(OccultationService::class)->global(PlanetBody::MARS, 2460310.5, 0), '>= 1'],
]);

it('passes the library message through', function (Closure $call, string $message) {
    expect($call)->toThrow(CalculationFailedException::class, $message);
})->with([
    'unknown star' => [fn () => app(OccultationService::class)->global('Nosuchstar', 2460310.5, 1), 'Nosuchstar'],
    'never occulted, global' => [fn () => app(OccultationService::class)->global('Sirius', 2460310.5, 1), 'occultation never occurs'],
    'never occulted, local' => [fn () => app(OccultationService::class)->local('Sirius', 2460310.5, new GeoPosition(52.0, 21.0), 1), 'occultation never occurs'],
]);
