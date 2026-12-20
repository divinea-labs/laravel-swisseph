<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\DiscMode;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Section;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Exceptions\CalculationFailedException;
use DivineaLabs\Swisseph\Exceptions\CalculationTimedOutException;
use DivineaLabs\Swisseph\Exceptions\EphemerisFallbackException;
use DivineaLabs\Swisseph\Exceptions\UnsupportedEventBodyException;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\Events\RiseTransitService;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\SwissEphException;
use DivineaLabs\Swisseph\Support\Calendar;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

function riseServiceWarsaw(): GeoPosition
{
    return new GeoPosition(52.2297, 21.0122, 100.0);
}

function riseServiceJd(): float
{
    return Calendar::julianDay(Carbon::parse('2026-12-19', 'UTC'));
}

/** @return list<array{rise: ?float, set: ?float}> */
function riseServiceMoon(): array
{
    return app(RiseTransitService::class)->riseSets(PlanetBody::MOON, riseServiceJd(), riseServiceJd() + 3, riseServiceWarsaw(), RiseTransitService::riseFlags(DiscMode::BOTTOM), 1013.25, 15.0);
}

it('maps the disc mode and refraction to swe_rise_trans flags', function () {
    expect(RiseTransitService::riseFlags(DiscMode::BOTTOM))->toBe(C::SE_BIT_DISC_BOTTOM)
        ->and(RiseTransitService::riseFlags(DiscMode::CENTER))->toBe(C::SE_BIT_DISC_CENTER)
        ->and(RiseTransitService::riseFlags(DiscMode::HINDU))->toBe(C::SE_BIT_HINDU_RISING)
        ->and(RiseTransitService::riseFlags(DiscMode::CENTER, refraction: false))->toBe(C::SE_BIT_DISC_CENTER | C::SE_BIT_NO_REFRACTION);
});

it('finds no rise or set of the Sun in the polar night', function () {
    $at = new GeoPosition(78.2232, 15.6267);
    $jd = riseServiceJd();
    $service = app(RiseTransitService::class);

    expect($service->riseSet(PlanetBody::SUN, $jd, $at, RiseTransitService::riseFlags(DiscMode::BOTTOM), 1013.25, 15.0))->toBeNull()
        ->and($service->riseSets(PlanetBody::SUN, $jd, $jd + 10, $at, RiseTransitService::riseFlags(DiscMode::BOTTOM), 1013.25, 15.0))->toBe([]);
});

it('selects the body asked for: Chiron and the mean node are not the Moon', function () {
    $times = fn (PlanetBody $body) => app(RiseTransitService::class)->riseSets($body, riseServiceJd(), riseServiceJd() + 3, riseServiceWarsaw(), RiseTransitService::riseFlags(DiscMode::BOTTOM), 1013.25, 15.0);

    expect($times(PlanetBody::CHIRON))->not->toBeEmpty()->not->toBe($times(PlanetBody::MOON))
        ->and($times(PlanetBody::MEAN_NODE))->not->toBe($times(PlanetBody::MOON))
        ->and($times(PlanetBody::CHIRON))->not->toBe($times(PlanetBody::MEAN_NODE));
});

it('computes the interpolated apogee, which swetest cannot select for an event', function () {
    $times = fn (PlanetBody $body) => app(RiseTransitService::class)->riseSets($body, riseServiceJd(), riseServiceJd() + 3, riseServiceWarsaw(), RiseTransitService::riseFlags(DiscMode::CENTER), 1013.25, 15.0);
    $interpolated = $times(PlanetBody::INTP_APOG);
    $mean = $times(PlanetBody::MEAN_APOG);

    // within a few degrees of the mean apogee: rises within an hour of it, not at the same instant
    expect($interpolated)->toHaveCount(count($mean))
        ->and(abs($interpolated[0]['rise'] - $mean[0]['rise']))->toBeLessThan(1 / 24)->toBeGreaterThan(0.0);
});

it('rejects bodies that cannot rise for an observer on the Earth', function (PlanetBody $body) {
    app(RiseTransitService::class)->riseSet($body, riseServiceJd(), riseServiceWarsaw(), RiseTransitService::riseFlags(DiscMode::BOTTOM), 1013.25, 15.0);
})->with([PlanetBody::EARTH, PlanetBody::ECL_NUT, PlanetBody::NPLANETS])->throws(UnsupportedEventBodyException::class);

it('rejects the same bodies for meridian transits', function (PlanetBody $body) {
    app(RiseTransitService::class)->transits($body, riseServiceJd(), riseServiceWarsaw(), 1);
})->with([PlanetBody::EARTH, PlanetBody::ECL_NUT, PlanetBody::NPLANETS])->throws(UnsupportedEventBodyException::class);

it('rejects a transit count below one', function () {
    app(RiseTransitService::class)->transits(PlanetBody::SUN, riseServiceJd(), riseServiceWarsaw(), 0);
})->throws(InvalidArgumentException::class);

it('passes the library message of an unknown star through', function (Closure $call) {
    expect($call)->toThrow(CalculationFailedException::class, 'Nosuchstar not found');
})->with([
    'rise' => [fn () => app(RiseTransitService::class)->riseSets('Nosuchstar', riseServiceJd(), riseServiceJd() + 2, riseServiceWarsaw(), RiseTransitService::riseFlags(DiscMode::BOTTOM), 1013.25, 15.0)],
    'transit' => [fn () => app(RiseTransitService::class)->transits('Nosuchstar', riseServiceJd(), riseServiceWarsaw(), 2)],
]);

it('leaks no library state from positions into risings and meridian transits', function () {
    $transits = fn () => app(RiseTransitService::class)->transits(PlanetBody::MOON, riseServiceJd(), riseServiceWarsaw(), 3);
    $riseAlone = riseServiceMoon();
    $transitsAlone = $transits();

    // sidereal, topocentric and house state at another place
    Swisseph::positions()->at('2026-12-19 12:00:00')->location(28.6139, 77.209, 216.0)
        ->sidereal(Sidereal::LAHIRI)->observer(ObserverPosition::TOPOCENTRIC)
        ->houses(HouseSystems::WHOLE_SIGN)->with(Section::HORIZONTAL, Section::HOUSE_POSITION)->get();
    $riseAfter = riseServiceMoon();
    app(RiseTransitService::class)->riseSets(PlanetBody::SUN, riseServiceJd(), riseServiceJd() + 2, new GeoPosition(-33.9, 151.2, 50.0), RiseTransitService::riseFlags(DiscMode::HINDU), 900.0, 30.0);

    expect($riseAfter)->toBe($riseAlone)
        ->and($transits())->toBe($transitsAlone);
});

it('stops a long search once swisseph.timeout has passed', function (Closure $run) {
    config()->set('swisseph.timeout', 0.001);

    expect($run)->toThrow(CalculationTimedOutException::class, 'swisseph.timeout');
})->with([
    'rise and set' => [fn () => app(RiseTransitService::class)->riseSets(PlanetBody::MOON, riseServiceJd(), riseServiceJd() + 2000, riseServiceWarsaw(), RiseTransitService::riseFlags(DiscMode::BOTTOM), 1013.25, 15.0)],
    'meridian transits' => [fn () => app(RiseTransitService::class)->transits(PlanetBody::MOON, riseServiceJd(), riseServiceWarsaw(), 3000)],
]);

it('logs an ephemeris fallback once, after computing', function () {
    $empty = sys_get_temp_dir().'/swisseph-empty-'.getmypid();
    @mkdir($empty);
    config()->set('swisseph.ephemeris_dir', $empty);
    config()->set('swisseph.on_ephemeris_fallback', 'log');
    Log::spy();

    $pairs = riseServiceMoon();

    expect($pairs)->not->toBeEmpty();
    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $m) => str_contains($m, 'sepl_18.se1') || str_contains($m, 'semo_18.se1'));
});

it('throws on an ephemeris fallback when configured to', function () {
    $empty = sys_get_temp_dir().'/swisseph-empty-'.getmypid();
    @mkdir($empty);
    config()->set('swisseph.ephemeris_dir', $empty);
    config()->set('swisseph.on_ephemeris_fallback', 'throw');

    app(RiseTransitService::class)->transits(PlanetBody::SUN, riseServiceJd(), riseServiceWarsaw(), 1);
})->throws(EphemerisFallbackException::class, 'sepl_18.se1');

it('reports no fallback when every file is there', function () {
    Log::spy();

    riseServiceMoon();
    app(RiseTransitService::class)->transits(PlanetBody::MOON, riseServiceJd(), riseServiceWarsaw(), 2);

    Log::shouldNotHaveReceived('warning');
});

it('reports a fallback met after the start of a search', function (Closure $run) {
    // the CI subset holds the 1800–2400 files only: these searches start on 30 December 2399 and run past 2400
    config()->set('swisseph.ephemeris_dir', ciEpheSubset());
    config()->set('swisseph.on_ephemeris_fallback', 'log');
    Log::spy();

    $run(Calendar::julianDay(Carbon::parse('2399-12-30', 'UTC')));

    Log::shouldHaveReceived('warning')->once()->withArgs(fn (string $m) => str_contains($m, '_24.se1'));
})->with([
    'one rise and set' => [fn (float $jd) => app(RiseTransitService::class)->riseSet(PlanetBody::SUN, $jd + 1.75, riseServiceWarsaw(), RiseTransitService::riseFlags(DiscMode::BOTTOM), 1013.25, 15.0)],
    'rise and set' => [fn (float $jd) => app(RiseTransitService::class)->riseSets(PlanetBody::SUN, $jd, $jd + 6, riseServiceWarsaw(), RiseTransitService::riseFlags(DiscMode::BOTTOM), 1013.25, 15.0)],
    'meridian transits' => [fn (float $jd) => app(RiseTransitService::class)->transits(PlanetBody::SUN, $jd, riseServiceWarsaw(), 6)],
]);

it('lets the same day\'s swe_rise_trans() report a position the circumpolar shortcut cannot compute', function () {
    // no files: Moshier until JD 2818000.5 (April 3003), then swe_calc_ut() fails. At 80° N the Sun
    // stays up from the start, so the search skips days on the circumpolar shortcut until it fails
    config()->set('swisseph.ephemeris_dir', sys_get_temp_dir().'/swisseph-no-such-dir');

    try {
        app(RiseTransitService::class)->riseSets(PlanetBody::SUN, 2817995.5, 2818005.5, new GeoPosition(80.0, 21.0), RiseTransitService::riseFlags(DiscMode::BOTTOM), 1013.25, 15.0);
        $error = null;
    } catch (SwissEphException $e) {
        $error = $e->getMessage();
    }

    // the library's own message from swe_rise_trans(), not the shortcut's swe_calc_ut() one
    expect($error)->toBe("SwissEph file 'sepl_30.se1' not found in PATH '".sys_get_temp_dir()."/swisseph-no-such-dir/'");
});
