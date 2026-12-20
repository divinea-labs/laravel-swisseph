<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\DiscMode;
use DivineaLabs\Swisseph\Enums\EclipseType;
use DivineaLabs\Swisseph\Enums\FixedStar;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\OccultationVisibility;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Section;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Exceptions\CalculationTimedOutException;
use DivineaLabs\Swisseph\Exceptions\EphemerisFallbackException;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\Events\EclipseService;
use DivineaLabs\Swisseph\Native\Events\OccultationService;
use DivineaLabs\Swisseph\Native\Events\RiseTransitService;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Calendar;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

/** 2024-01-01 00:00 UT */
function eclipseServiceJd(): float
{
    return 2460310.5;
}

/** Every eclipse and occultation search once, as plain arrays. */
function eclipseServiceRuns(): array
{
    $eclipses = app(EclipseService::class);
    $occultations = app(OccultationService::class);
    $dallas = new GeoPosition(32.7767, -96.797, 150.0);

    return array_map(fn (array $events) => array_map(fn ($e) => $e->toArray(), $events), [
        'solar global' => $eclipses->solarGlobal(eclipseServiceJd(), 2),
        'solar local' => $eclipses->solarLocal(eclipseServiceJd(), $dallas, 2),
        'lunar global' => $eclipses->lunarGlobal(eclipseServiceJd(), 3),
        'occultation global' => $occultations->global(PlanetBody::MARS, eclipseServiceJd(), 2),
        'occultation local' => $occultations->local(FixedStar::ALDEBARAN->value, 2463963.5, new GeoPosition(52.2297, 21.0122, 100.0), 2),
    ]);
}

it('returns eclipses in time order, backward too', function () {
    $service = app(EclipseService::class);
    $forward = $service->solarGlobal(eclipseServiceJd(), 3);
    $backward = $service->lunarGlobal(eclipseServiceJd(), 3, backward: true);

    expect(array_map(fn ($e) => $e->maxAt->format('Y-m-d'), $forward))->toBe(['2024-04-08', '2024-10-02', '2025-03-29'])
        ->and($backward[0]->julianDay)->toBeGreaterThan($backward[1]->julianDay)
        ->and($backward[0]->julianDay)->toBeLessThan(eclipseServiceJd());
});

it('keeps only the eclipse types asked for', function () {
    $service = app(EclipseService::class);

    expect(array_map(fn ($e) => $e->type, $service->lunarGlobal(eclipseServiceJd(), 2, C::SE_ECL_TOTAL)))->toBe([EclipseType::TOTAL, EclipseType::TOTAL])
        ->and(array_map(fn ($e) => $e->type, $service->solarLocal(eclipseServiceJd(), new GeoPosition(32.7767, -96.797), 1, C::SE_ECL_TOTAL)))->toBe([EclipseType::TOTAL]);
});

it('computes the duration of a central eclipse at the place of maximum at sea level', function () {
    $eclipse = app(EclipseService::class)->solarGlobal(eclipseServiceJd(), 1)[0];
    $there = app(EclipseService::class)->solarLocal($eclipse->julianDay - 10, new GeoPosition($eclipse->location->latitude, $eclipse->location->longitude, 0.0), 1)[0];

    expect($eclipse->duration)->toBe($there->duration)
        ->and($eclipse->duration)->toEqualWithDelta(268.03, 0.01);
});

it('rejects a count below one', function () {
    app(EclipseService::class)->lunarGlobal(eclipseServiceJd(), 0);
})->throws(InvalidArgumentException::class, '>= 1');

it('leaks no library state into eclipses and occultations', function () {
    $alone = eclipseServiceRuns();

    // sidereal, topocentric and house state at another place, a rise elsewhere, a local eclipse elsewhere
    Swisseph::positions()->at('2026-12-19 12:00:00')->location(28.6139, 77.209, 216.0)
        ->sidereal(Sidereal::LAHIRI)->observer(ObserverPosition::TOPOCENTRIC)
        ->houses(HouseSystems::WHOLE_SIGN)->with(Section::HORIZONTAL, Section::HOUSE_POSITION)->get();
    app(RiseTransitService::class)->riseSets(PlanetBody::MOON, 2461393.5, 2461396.5, new GeoPosition(-33.9, 151.2, 50.0), RiseTransitService::riseFlags(DiscMode::BOTTOM), 1013.25, 15.0);
    app(EclipseService::class)->solarLocal(eclipseServiceJd(), new GeoPosition(-33.9, 151.2, 500.0), 1);
    app(OccultationService::class)->local('Spica', eclipseServiceJd(), new GeoPosition(-33.9, 151.2, 500.0), 1);

    expect(eclipseServiceRuns())->toEqual($alone);
});

it('stops a long search once swisseph.timeout has passed', function (Closure $run) {
    config()->set('swisseph.timeout', 0.001);

    expect($run)->toThrow(CalculationTimedOutException::class, 'swisseph.timeout');
})->with([
    'solar global' => [fn () => app(EclipseService::class)->solarGlobal(eclipseServiceJd(), 300)],
    'solar local' => [fn () => app(EclipseService::class)->solarLocal(eclipseServiceJd(), new GeoPosition(52.0, 21.0), 300)],
    'lunar global' => [fn () => app(EclipseService::class)->lunarGlobal(eclipseServiceJd(), 300)],
    'occultation global' => [fn () => app(OccultationService::class)->global(PlanetBody::VENUS, eclipseServiceJd(), 300)],
    'occultation local' => [fn () => app(OccultationService::class)->local('Spica', eclipseServiceJd(), new GeoPosition(52.0, 21.0), 300)],
]);

it('does not bound a search when swisseph.timeout is 0 or null', function (mixed $timeout) {
    config()->set('swisseph.timeout', $timeout);

    expect(app(EclipseService::class)->lunarGlobal(eclipseServiceJd(), 20))->toHaveCount(20);
})->with([0, null, '0']);

it('logs an ephemeris fallback once, after computing', function (Closure $run) {
    $empty = sys_get_temp_dir().'/swisseph-empty-'.getmypid();
    @mkdir($empty);
    config()->set('swisseph.ephemeris_dir', $empty);
    config()->set('swisseph.on_ephemeris_fallback', 'log');
    Log::spy();

    expect($run())->not->toBeEmpty();
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $m) => str_contains($m, 'sepl_18.se1') || str_contains($m, 'semo_18.se1'));
})->with([
    'solar global' => [fn () => app(EclipseService::class)->solarGlobal(eclipseServiceJd(), 2)],
    'solar local' => [fn () => app(EclipseService::class)->solarLocal(eclipseServiceJd(), new GeoPosition(52.0, 21.0), 2)],
    'lunar global' => [fn () => app(EclipseService::class)->lunarGlobal(eclipseServiceJd(), 2)],
    'occultation global' => [fn () => app(OccultationService::class)->global(PlanetBody::MARS, eclipseServiceJd(), 2)],
    'occultation local' => [fn () => app(OccultationService::class)->local('Spica', eclipseServiceJd(), new GeoPosition(52.0, 21.0), 2)],
]);

it('reports a fallback in a later part of a long search', function (Closure $run) {
    // the CI subset holds the 1800–2400 files only: the search starts in October 2399, its last events after 2400
    config()->set('swisseph.ephemeris_dir', ciEpheSubset());
    config()->set('swisseph.on_ephemeris_fallback', 'log');
    Log::spy();

    $events = $run();

    expect($events)->not->toBeEmpty()
        ->and(Calendar::fromJulianDay(end($events)->julianDay)->year)->toBeGreaterThanOrEqual(2400);
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $m) => str_contains($m, '_24.se1'));
})->with([
    'solar global' => [fn () => app(EclipseService::class)->solarGlobal(2597549.5, 4)],
    'solar local' => [fn () => app(EclipseService::class)->solarLocal(2597549.5, new GeoPosition(52.0, 21.0), 2)],
    'lunar global' => [fn () => app(EclipseService::class)->lunarGlobal(2597549.5, 4)],
    'occultation global' => [fn () => app(OccultationService::class)->global(PlanetBody::MARS, 2597549.5, 3)],
    'occultation local' => [fn () => app(OccultationService::class)->local('Spica', 2597549.5, new GeoPosition(-33.9, 151.2), 2)],
]);

it('throws on an ephemeris fallback when configured to', function (Closure $run) {
    $empty = sys_get_temp_dir().'/swisseph-empty-'.getmypid();
    @mkdir($empty);
    config()->set('swisseph.ephemeris_dir', $empty);
    config()->set('swisseph.on_ephemeris_fallback', 'throw');

    expect($run)->toThrow(EphemerisFallbackException::class, 'sepl_18.se1');
})->with([
    'eclipse' => [fn () => app(EclipseService::class)->lunarGlobal(eclipseServiceJd(), 1)],
    'occultation' => [fn () => app(OccultationService::class)->global(PlanetBody::MARS, eclipseServiceJd(), 1)],
]);

it('reports no fallback when every file is there', function () {
    Log::spy();

    eclipseServiceRuns();

    Log::shouldNotHaveReceived('warning');
});

it('tells which part of a local occultation daylight hides', function () {
    $at = new GeoPosition(52.0, 21.0);
    $service = app(OccultationService::class);

    // 2 November 2013: Spica's occultation ends by daylight; 2006 Mars' begins by daylight; by night: no remark
    $sunrise = $service->local('Spica', 2456590.5, $at, 1)[0];
    $sunset = $service->local(PlanetBody::MARS, 2453900.5, $at, 1)[0];
    $night = $service->local(PlanetBody::MARS, 2451544.5, $at, 1)[0];

    expect($sunrise->visibility)->toBe(OccultationVisibility::SUNRISE)
        ->and($sunset->visibility)->toBe(OccultationVisibility::SUNSET)
        ->and($night->visibility)->toBeNull();
});

it('refuses a local solar search whose types no local eclipse has, instead of searching to the end of the ephemeris', function (int $types) {
    config()->set('swisseph.timeout', 10);

    app(EclipseService::class)->solarLocal(eclipseServiceJd(), new GeoPosition(52.0, 21.0), 1, $types);
})->with([
    'central only' => C::SE_ECL_CENTRAL,
    'non-central only' => C::SE_ECL_NONCENTRAL,
    'hybrid only' => C::SE_ECL_ANNULAR_TOTAL,
])->throws(InvalidArgumentException::class, 'total, annular or partial');
