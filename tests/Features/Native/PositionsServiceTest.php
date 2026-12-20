<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\AstroTimeFrame;
use DivineaLabs\Swisseph\Data\Frame\BodyRef;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Exceptions\CalculationFailedException;
use DivineaLabs\Swisseph\Exceptions\CalculationTimedOutException;
use DivineaLabs\Swisseph\Exceptions\EphemerisFallbackException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\Positions\PositionsRequest;
use DivineaLabs\Swisseph\Native\Positions\PositionsService;
use DivineaLabs\Swisseph\Support\Calendar;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

function positionsServiceRequest(array $overrides = []): PositionsRequest
{
    return new PositionsRequest(...array_merge([
        'at' => Carbon::parse('2024-01-01 12:00', 'UTC'),
        'bodies' => PositionsRequest::defaultBodies(),
    ], $overrides));
}

it('uses the default body set of swetest -pd', function () {
    expect(array_map(fn (BodyRef $b) => $b->key(), PositionsRequest::defaultBodies()))
        ->toBe(['sun', 'moon', 'mercury', 'venus', 'mars', 'jupiter', 'saturn', 'uranus', 'neptune', 'pluto', 'mean_node', 'true_node', 'mean_apog']);
});

it('fills the frame values of a geocentric request', function () {
    $frame = app(PositionsService::class)->frame(positionsServiceRequest());

    expect($frame->at->toIso8601String())->toBe('2024-01-01T12:00:00+00:00')
        ->and($frame->julianDayUt)->toBe(2460311.0)
        ->and($frame->location)->toBeNull()
        ->and($frame->siderealTime)->toBeNull()
        ->and($frame->houses)->toBeNull()
        ->and($frame->context->observer)->toBe(ObserverPosition::GEOCENTRIC)
        ->and($frame->context->center)->toBeNull()
        ->and($frame->context->sidereal)->toBeNull()
        ->and($frame->context->ayanamsha)->toBeNull()
        ->and($frame->context->ephemeris)->toBe(EphemerisKind::SWISS)
        ->and($frame->context->flags)->toBe(C::SEFLG_SWIEPH | C::SEFLG_SPEED)
        ->and($frame->body(PlanetBody::SUN)->ecliptic->longitude)->toEqualWithDelta(280.5484951, 1e-7);
});

it('maps calculation options to library flags', function () {
    expect((new CalculationOptions)->flags())->toBe(C::SEFLG_SWIEPH)
        ->and((new CalculationOptions(EphemerisKind::MOSHIER, truePositions: true, noNutation: true))->flags())
        ->toBe(C::SEFLG_MOSEPH | C::SEFLG_TRUEPOS | C::SEFLG_NONUT)
        ->and((new CalculationOptions(EphemerisKind::JPL, j2000: true, icrs: true, noAberration: true, noDeflection: true))->flags())
        ->toBe(C::SEFLG_JPLEPH | C::SEFLG_J2000 | C::SEFLG_ICRS | C::SEFLG_NOABERR | C::SEFLG_NOGDEFL);
});

it('reads calculation options from config', function () {
    expect(CalculationOptions::fromConfig())->toEqual(new CalculationOptions);

    config()->set('swisseph.ephemeris', 'moshier');
    config()->set('swisseph.calculation', ['true_positions' => true, 'no_nutation' => true, 'j2000' => false, 'icrs' => false, 'no_aberration' => true, 'no_deflection' => false]);

    expect(CalculationOptions::fromConfig())->toEqual(new CalculationOptions(EphemerisKind::MOSHIER, truePositions: true, noNutation: true, noAberration: true));

    config()->set('swisseph.ephemeris', 'nasa');
    expect(fn () => CalculationOptions::fromConfig())->toThrow(InvalidArgumentException::class, 'nasa');
});

it('records Moshier and logs one warning when the ephemeris files for the date are missing', function () {
    allowEphemerisFallback();
    $dir = sys_get_temp_dir().'/swisseph-only-18-'.getmypid();
    @mkdir($dir);
    copy(nativeEpheDir().'/sepl_18.se1', $dir.'/sepl_18.se1');
    config()->set('swisseph.ephemeris_dir', $dir);
    Log::spy();

    try {
        $frame = app(PositionsService::class)->frame(positionsServiceRequest(['at' => Calendar::fromYmd(-3000, 1, 1)]));
        $series = iterator_to_array(app(PositionsService::class)->frames(positionsServiceRequest(['at' => Calendar::fromYmd(-3000, 1, 1)]), 3, 1.0));
    } finally {
        array_map('unlink', glob($dir.'/*') ?: []);
        rmdir($dir);
    }

    expect($frame->context->ephemeris)->toBe(EphemerisKind::MOSHIER)
        ->and($series)->toHaveCount(3)
        ->and($series[2]->context->ephemeris)->toBe(EphemerisKind::MOSHIER);
    Log::shouldHaveReceived('warning')->once();
});

it('records Moshier when only the Moon file is missing, also for a repeated frame and a frame without the Moon', function () {
    allowEphemerisFallback();
    // the library takes the Moon from Moshier, keeps SEFLG_SWIEPH and says so only in serr
    config()->set('swisseph.ephemeris_dir', epheDirWithoutMoon());
    Log::spy();

    $first = app(PositionsService::class)->frame(positionsServiceRequest());
    $again = app(PositionsService::class)->frame(positionsServiceRequest());
    $mars = app(PositionsService::class)->frame(positionsServiceRequest(['bodies' => [BodyRef::planet(PlanetBody::MARS)]]));
    config()->set('swisseph.on_ephemeris_fallback', 'throw');

    expect($first->context->ephemeris)->toBe(EphemerisKind::MOSHIER)
        ->and($again->context->ephemeris)->toBe(EphemerisKind::MOSHIER)
        ->and($mars->context->ephemeris)->toBe(EphemerisKind::MOSHIER)
        ->and(fn () => app(PositionsService::class)->frame(positionsServiceRequest()))
        ->toThrow(EphemerisFallbackException::class, 'using Moshier eph. for moon');
    Log::shouldHaveReceived('warning')->once(); // one message, logged once per process
});

it('records Moshier for a topocentric frame when only the Moon file is missing', function () {
    allowEphemerisFallback();
    // with SEFLG_TOPOCTR the library clears serr (swe_deltat_ex) after writing the Moon warning
    config()->set('swisseph.ephemeris_dir', epheDirWithoutMoon());
    $topocentric = fn (array $bodies) => app(PositionsService::class)->frame(positionsServiceRequest([
        'bodies' => $bodies, 'observer' => ObserverPosition::TOPOCENTRIC, 'location' => new GeoPosition(52.2297, 21.0122, 100.0),
    ]));

    expect($topocentric([BodyRef::planet(PlanetBody::MOON), BodyRef::planet(PlanetBody::SUN)])->context->ephemeris)->toBe(EphemerisKind::MOSHIER)
        ->and($topocentric([BodyRef::planet(PlanetBody::MARS)])->context->ephemeris)->toBe(EphemerisKind::MOSHIER);
});

it('records Moshier for a frame whose bodies the library answers from an Earth it computed with the Moshier Moon', function () {
    allowEphemerisFallback();
    // fictitious bodies reuse the Earth an earlier call saved at the same date, without its warning
    config()->set('swisseph.ephemeris_dir', epheDirWithoutMoon());
    app(PositionsService::class)->frame(positionsServiceRequest(['bodies' => [BodyRef::planet(PlanetBody::SUN)]]));

    expect(app(PositionsService::class)->frame(positionsServiceRequest(['bodies' => [BodyRef::planet(PlanetBody::CUPIDO)]]))->context->ephemeris)
        ->toBe(EphemerisKind::MOSHIER);
});

it('keeps Swiss for a frame of the analytic lunar points when only the Moon file is missing', function () {
    config()->set('swisseph.ephemeris_dir', epheDirWithoutMoon());
    config()->set('swisseph.on_ephemeris_fallback', 'throw');

    $frame = app(PositionsService::class)->frame(positionsServiceRequest(['bodies' => [BodyRef::planet(PlanetBody::MEAN_NODE), BodyRef::planet(PlanetBody::MEAN_APOG)]]));

    expect($frame->context->ephemeris)->toBe(EphemerisKind::SWISS);
});

it('records Moshier when a long ephe path leaves the library no room for the Moon warning', function () {
    allowEphemerisFallback();
    // sweph.c appends "using Moshier eph. for moon" only while serr has room: a path of 173+ characters
    config()->set('swisseph.ephemeris_dir', epheDirWithoutMoon(minLength: 180));

    expect(app(PositionsService::class)->frame(positionsServiceRequest(['bodies' => [BodyRef::planet(PlanetBody::MOON)]]))->context->ephemeris)
        ->toBe(EphemerisKind::MOSHIER);
});

it('throws on an ephemeris fallback when the policy says so', function () {
    config()->set('swisseph.on_ephemeris_fallback', 'throw');
    config()->set('swisseph.ephemeris_dir', sys_get_temp_dir().'/swisseph-no-such-dir');

    expect(fn () => app(PositionsService::class)->frame(positionsServiceRequest()))
        ->toThrow(EphemerisFallbackException::class);
});

it('reports a fallback seen only by the relation reference, not by the body', function () {
    // no files: the mean node is analytic and needs none, the Sun (the reference) falls back to Moshier
    config()->set('swisseph.ephemeris_dir', sys_get_temp_dir().'/swisseph-no-such-dir');
    $request = fn (?array $relation) => positionsServiceRequest(['bodies' => [BodyRef::planet(PlanetBody::MEAN_NODE)], 'relation' => $relation]);

    $alone = app(PositionsService::class)->frame($request(null));
    config()->set('swisseph.on_ephemeris_fallback', 'throw');

    expect($alone->context->ephemeris)->toBe(EphemerisKind::SWISS)
        ->and(fn () => app(PositionsService::class)->frame($request([BodyRef::planet(PlanetBody::SUN), 'difference'])))
        ->toThrow(EphemerisFallbackException::class, 'not found');
});

it('steps frames by the given number of days', function () {
    $frames = iterator_to_array(app(PositionsService::class)->frames(positionsServiceRequest(), 3, 0.5));
    $alone = app(PositionsService::class)->frame(positionsServiceRequest(['at' => Carbon::parse('2024-01-02 12:00', 'UTC')]));

    expect($frames)->toHaveCount(3)->each->toBeInstanceOf(AstroTimeFrame::class)
        ->and(array_map(fn (AstroTimeFrame $f) => $f->at->toIso8601String(), $frames))
        ->toBe(['2024-01-01T12:00:00+00:00', '2024-01-02T00:00:00+00:00', '2024-01-02T12:00:00+00:00'])
        ->and($frames[2]->julianDayUt)->toBe(2460312.0)
        ->and($frames[2]->toArray())->toEqual($alone->toArray());
});

it('times out between frames', function () {
    config()->set('swisseph.timeout', 0.001);

    expect(fn () => iterator_to_array(app(PositionsService::class)->frames(positionsServiceRequest(), 3000, 1.0)))
        ->toThrow(CalculationTimedOutException::class);
});

it('does not count the consumer\'s time between frames against the timeout', function () {
    config()->set('swisseph.timeout', 0.2);
    $frames = 0;

    foreach (app(PositionsService::class)->frames(positionsServiceRequest(['bodies' => [BodyRef::planet(PlanetBody::SUN)]]), 5, 1.0) as $frame) {
        usleep(100_000); // the consumer works 0.5 s in all, the library a few milliseconds
        $frames++;
    }

    expect($frames)->toBe(5);
});

it('reports a fallback in a series at the first frame that has it', function () {
    config()->set('swisseph.on_ephemeris_fallback', 'throw');
    config()->set('swisseph.ephemeris_dir', sys_get_temp_dir().'/swisseph-no-such-dir');
    $seen = 0;

    try {
        foreach (app(PositionsService::class)->frames(positionsServiceRequest(), 3, 1.0) as $frame) {
            $seen++;
        }
    } catch (EphemerisFallbackException) {
    }

    expect($seen)->toBe(0);
});

it('logs a fallback in a series even when the consumer stops after the first frame', function () {
    allowEphemerisFallback();
    config()->set('swisseph.ephemeris_dir', sys_get_temp_dir().'/swisseph-no-such-dir');
    Log::spy();

    foreach (app(PositionsService::class)->frames(positionsServiceRequest(['at' => Carbon::parse('1801-02-03 12:00', 'UTC')]), 3, 1.0) as $frame) {
        break;
    }

    Log::shouldHaveReceived('warning')->once();
});

it('throws the library message for an unknown fixed star', function () {
    // swe_fixstar2's message (swetest, on swe_fixstar, prints "star NoSuchStar not found")
    expect(fn () => app(PositionsService::class)->frame(positionsServiceRequest(['bodies' => [BodyRef::star('NoSuchStar')]])))
        ->toThrow(CalculationFailedException::class, 'could not find star name nosuchstar');
});

it('leaks no library state from a sidereal topocentric request into the next one', function () {
    $service = app(PositionsService::class);
    $plain = positionsServiceRequest(['location' => new GeoPosition(52.0, 21.0, 100.0), 'options' => new CalculationOptions(noNutation: true)]);
    $alone = $service->frame($plain)->toArray();

    $special = $service->frame(positionsServiceRequest([
        'location' => new GeoPosition(-33.9, 18.4, 10.0),
        'observer' => ObserverPosition::TOPOCENTRIC,
        'sidereal' => Sidereal::LAHIRI,
    ]));

    expect($special->context->sidereal)->toBe(Sidereal::LAHIRI)
        ->and($special->context->ayanamsha)->toBeFloat()
        ->and($special->context->flags & C::SEFLG_SIDEREAL)->toBe(C::SEFLG_SIDEREAL)
        ->and($service->frame($plain)->toArray())->toEqual($alone);
});

it('requires a location for topocentric positions', function () {
    expect(fn () => app(PositionsService::class)->frame(positionsServiceRequest(['observer' => ObserverPosition::TOPOCENTRIC])))
        ->toThrow(InvalidArgumentException::class, 'location');
});
