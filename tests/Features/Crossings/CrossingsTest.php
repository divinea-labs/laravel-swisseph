<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\CrossingData;
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Exceptions\CalculationFailedException;
use DivineaLabs\Swisseph\Exceptions\CalculationTimedOutException;
use DivineaLabs\Swisseph\Exceptions\CrossingTargetNotSetException;
use DivineaLabs\Swisseph\Exceptions\EphemerisFallbackException;
use DivineaLabs\Swisseph\Exceptions\InvalidStepCountException;
use DivineaLabs\Swisseph\Exceptions\UnsupportedEventBodyException;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Calendar;
use DivineaLabs\Swisseph\Support\Crossings\CrossingsBuilder;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

/** The ecliptic longitude of $body at $at through the positions pipeline. */
function crossingLongitude(PlanetBody $body, Carbon $at, ObserverPosition $observer = ObserverPosition::GEOCENTRIC, ?Sidereal $sidereal = null): float
{
    $positions = Swisseph::positions()->at($at)->bodies($body)->observer($observer);
    if ($sidereal !== null) {
        $positions->sidereal($sidereal);
    }

    return $positions->get()->body($body)->ecliptic->longitude;
}

/** Signed distance of $longitude from $target in (-180°, 180°]. */
function crossingsArcFrom(float $longitude, float $target): float
{
    $d = fmod($longitude - $target, 360.0);

    return $d > 180.0 ? $d - 360.0 : ($d <= -180.0 ? $d + 360.0 : $d);
}

it('finds the March equinox as the Sun crossing 0°', function () {
    $crossing = Swisseph::crossings()->sun()->longitude(0.0)->after('2026-01-01')->first();

    // 2026 March equinox: 2026-03-20 14:46 UT (14:45:57.6)
    expect($crossing)->toBeInstanceOf(CrossingData::class)
        ->and($crossing->at->format('Y-m-d H:i:s'))->toBe('2026-03-20 14:45:57')
        ->and($crossing->at->timezoneName)->toBe('UTC')
        ->and(abs(Calendar::julianDay($crossing->at) - $crossing->julianDayUt) * 86400)->toBeLessThan(1e-3)
        ->and(abs(crossingsArcFrom(crossingLongitude(PlanetBody::SUN, $crossing->at), 0.0)))->toBeLessThan(1e-6)
        ->and($crossing->longitude)->toBeNull()
        ->and($crossing->latitude)->toBeNull();
});

it('finds consecutive Moon crossings a tropical month apart', function () {
    $crossings = Swisseph::crossings()->moon()->longitude(123.4)->after('2026-01-01')->next(3);

    expect($crossings)->toHaveCount(3);
    foreach ($crossings as $c) {
        expect(abs(crossingsArcFrom(crossingLongitude(PlanetBody::MOON, $c->at), 123.4)))->toBeLessThan(1e-6);
    }
    expect($crossings[0]->julianDayUt)->toBeGreaterThan(Calendar::julianDay(Carbon::parse('2026-01-01', 'UTC')))
        ->and($crossings[1]->julianDayUt - $crossings[0]->julianDayUt)->toBeGreaterThan(27.0)->toBeLessThan(27.7)
        ->and($crossings[2]->julianDayUt - $crossings[1]->julianDayUt)->toBeGreaterThan(27.0)->toBeLessThan(27.7);
});

it('finds the next Moon node crossing with the Moon on the ecliptic', function () {
    $crossing = Swisseph::crossings()->moonNode()->after('2026-01-01')->first();

    expect(abs($crossing->latitude))->toBeLessThan(1e-6)
        ->and($crossing->julianDayUt - Calendar::julianDay(Carbon::parse('2026-01-01', 'UTC')))->toBeGreaterThan(0.0)->toBeLessThan(14.0)
        ->and(abs(crossingsArcFrom(crossingLongitude(PlanetBody::MOON, $crossing->at), (float) $crossing->longitude)))->toBeLessThan(1e-6);

    $next = Swisseph::crossings()->moonNode()->after('2026-01-01')->next(2);
    expect($next[0]->toArray())->toEqual($crossing->toArray())
        ->and($next[1]->julianDayUt - $next[0]->julianDayUt)->toBeGreaterThan(12.0)->toBeLessThan(15.5);
});

it('finds heliocentric crossings of Mars after and before an instant', function () {
    $start = Calendar::julianDay(Carbon::parse('2026-01-01', 'UTC'));
    $after = Swisseph::crossings()->heliocentric(PlanetBody::MARS)->longitude(0.0)->after('2026-01-01')->first();
    $before = Swisseph::crossings()->heliocentric(PlanetBody::MARS)->longitude(0.0)->before('2026-01-01')->first();

    expect($after->julianDayUt)->toBeGreaterThan($start)
        ->and($before->julianDayUt)->toBeLessThan($start)
        // one sidereal period of Mars (686.98 d) apart
        ->and($after->julianDayUt - $before->julianDayUt)->toBeGreaterThan(685.0)->toBeLessThan(689.0)
        ->and(abs(crossingsArcFrom(crossingLongitude(PlanetBody::MARS, $after->at, ObserverPosition::HELIOCENTRIC), 0.0)))->toBeLessThan(1e-6)
        ->and(abs(crossingsArcFrom(crossingLongitude(PlanetBody::MARS, $before->at, ObserverPosition::HELIOCENTRIC), 0.0)))->toBeLessThan(1e-6);
});

it('lists earlier heliocentric crossings backwards', function () {
    $before = Swisseph::crossings()->heliocentric(PlanetBody::MARS)->longitude(0.0)->before('2026-01-01')->next(2);

    expect($before[0]->julianDayUt - $before[1]->julianDayUt)->toBeGreaterThan(685.0)->toBeLessThan(689.0);
});

it('finds sidereal crossings with the chosen ayanamsha', function () {
    $crossing = Swisseph::crossings()->sun()->longitude(0.0)->sidereal(Sidereal::LAHIRI)->after('2026-01-01')->first();

    // the Sun enters sidereal Aries (Lahiri) on 14 April
    expect($crossing->at->format('Y-m-d'))->toBe('2026-04-14')
        ->and(abs(crossingsArcFrom(crossingLongitude(PlanetBody::SUN, $crossing->at, sidereal: Sidereal::LAHIRI), 0.0)))->toBeLessThan(1e-6);
});

// Review Focus 5: a library error is not a crossing
it('throws the library error when the ephemeris cannot reach the date', function () {
    config()->set('swisseph.ephemeris_dir', ciEpheSubset());

    Swisseph::crossings()->heliocentric(PlanetBody::PLUTO)->longitude(10.0)->after('5400-01-01')->first();
})->throws(CalculationFailedException::class, "SwissEph file 'sepl_54.se1' not found");

it('stops a long search once swisseph.timeout has passed', function () {
    config()->set('swisseph.timeout', 0.01);

    Swisseph::crossings()->moon()->longitude(0.0)->after('2026-01-01')->next(100000);
})->throws(CalculationTimedOutException::class, 'swisseph.timeout');

it('rejects bodies without a heliocentric orbit', function (PlanetBody $body) {
    expect(fn () => Swisseph::crossings()->heliocentric($body))->toThrow(UnsupportedEventBodyException::class);
})->with([PlanetBody::SUN, PlanetBody::MOON, PlanetBody::MEAN_NODE, PlanetBody::OSCU_APOG, PlanetBody::INTP_APOG, PlanetBody::ECL_NUT]);

it('searches backwards only for heliocentric crossings', function (Closure $build) {
    expect(fn () => $build(Swisseph::crossings())->first())->toThrow(InvalidArgumentException::class, 'before()');
})->with([
    'sun' => fn (CrossingsBuilder $b) => $b->sun()->longitude(0.0)->before('2026-01-01'),
    'moon' => fn (CrossingsBuilder $b) => $b->before('2026-01-01')->moon()->longitude(0.0),
    'node' => fn (CrossingsBuilder $b) => $b->moonNode()->before('2026-01-01'),
]);

it('needs a kind of crossing', function () {
    Swisseph::crossings()->longitude(0.0)->first();
})->throws(CrossingTargetNotSetException::class);

it('needs a longitude except for the Moon node', function () {
    Swisseph::crossings()->sun()->after('2026-01-01')->first();
})->throws(CrossingTargetNotSetException::class, 'longitude()');

it('takes no longitude for the Moon node', function () {
    Swisseph::crossings()->moonNode()->longitude(10.0)->first();
})->throws(InvalidArgumentException::class);

it('rejects a non-finite longitude', function () {
    Swisseph::crossings()->sun()->longitude(NAN);
})->throws(InvalidArgumentException::class);

it('rejects a count below 1', function () {
    Swisseph::crossings()->sun()->longitude(0.0)->next(0);
})->throws(InvalidStepCountException::class);

it('leaks no library state into crossings, also from a sidereal search', function () {
    $alone = Swisseph::crossings()->moon()->longitude(50.0)->after('2026-01-01')->first()->toArray();

    Swisseph::crossings()->moon()->longitude(50.0)->sidereal(Sidereal::RAMAN)->after('2026-01-01')->first();
    Swisseph::positions()->at('2026-01-01')->sidereal(Sidereal::LAHIRI)->get();

    expect(Swisseph::crossings()->moon()->longitude(50.0)->after('2026-01-01')->first()->toArray())->toEqual($alone);
});

it('serialises a crossing with snake_case keys', function () {
    $node = Swisseph::crossings()->moonNode()->after('2026-01-01')->first();

    expect(array_keys($node->toArray()))->toBe(['at', 'julian_day_ut', 'longitude', 'latitude'])
        ->and($node->toArray()['at'])->toBe($node->at->format('Y-m-d\TH:i:s.uP'));
});

it('throws on an ephemeris fallback when configured to', function (Closure $search) {
    $empty = sys_get_temp_dir().'/swisseph-empty-'.getmypid();
    @mkdir($empty);
    config()->set('swisseph.ephemeris_dir', $empty);
    config()->set('swisseph.on_ephemeris_fallback', 'throw');

    expect($search)->toThrow(EphemerisFallbackException::class, '_18.se1');
})->with([
    'sun' => fn () => Swisseph::crossings()->sun()->longitude(0.0)->after('2026-01-01')->first(),
    'node' => fn () => Swisseph::crossings()->moonNode()->after('2026-01-01')->first(),
    'heliocentric' => fn () => Swisseph::crossings()->heliocentric(PlanetBody::MARS)->longitude(0.0)->before('2026-01-01')->first(),
]);

it('reports no fallback when every file is there, nor with the Moshier ephemeris', function () {
    Log::spy();

    Swisseph::crossings()->sun()->longitude(0.0)->after('2026-01-01')->first();
    Swisseph::crossings()->sun()->longitude(0.0)->after('2026-01-01')->options(new CalculationOptions(EphemerisKind::MOSHIER))->first();

    Log::shouldNotHaveReceived('warning');
});

it('lists consecutive heliocentric crossings of a slow body forwards, one revolution apart', function () {
    $crossings = Swisseph::crossings()->heliocentric(PlanetBody::SATURN)->longitude(100.0)->after('2026-01-01')->next(3);

    expect($crossings)->toHaveCount(3);
    foreach ($crossings as $c) {
        expect(abs(crossingsArcFrom(crossingLongitude(PlanetBody::SATURN, $c->at, ObserverPosition::HELIOCENTRIC), 100.0)))->toBeLessThan(1e-6);
    }
    // one sidereal period of Saturn (10 759 d) apart
    expect($crossings[0]->julianDayUt)->toBeGreaterThan(Calendar::julianDay(Carbon::parse('2026-01-01', 'UTC')))
        ->and($crossings[1]->julianDayUt - $crossings[0]->julianDayUt)->toBeGreaterThan(10700.0)->toBeLessThan(10800.0)
        ->and($crossings[2]->julianDayUt - $crossings[1]->julianDayUt)->toBeGreaterThan(10700.0)->toBeLessThan(10800.0);
});

it('finds sidereal Moon crossings at the sidereal longitude', function () {
    $crossings = Swisseph::crossings()->moon()->longitude(30.0)->sidereal(Sidereal::LAHIRI)->after('2026-01-01')->next(2);
    $tropical = Swisseph::crossings()->moon()->longitude(30.0)->after('2026-01-01')->first();

    foreach ($crossings as $c) {
        expect(abs(crossingsArcFrom(crossingLongitude(PlanetBody::MOON, $c->at, sidereal: Sidereal::LAHIRI), 30.0)))->toBeLessThan(1e-6);
    }
    // the ayanamsha (about 24°) moves the crossing by about two days
    expect(abs($crossings[0]->julianDayUt - $tropical->julianDayUt))->toBeGreaterThan(0.5);
});

it('finds sidereal Moon node crossings with the sidereal longitude of the Moon', function () {
    $crossing = Swisseph::crossings()->moonNode()->sidereal(Sidereal::LAHIRI)->after('2026-01-01')->first();
    $tropical = Swisseph::crossings()->moonNode()->after('2026-01-01')->first();

    expect($crossing->julianDayUt)->toEqualWithDelta($tropical->julianDayUt, 1e-6)
        ->and(abs($crossing->latitude))->toBeLessThan(1e-6)
        ->and(abs(crossingsArcFrom(crossingLongitude(PlanetBody::MOON, $crossing->at, sidereal: Sidereal::LAHIRI), (float) $crossing->longitude)))->toBeLessThan(1e-6)
        ->and(abs(crossingsArcFrom((float) $crossing->longitude, (float) $tropical->longitude)))->toBeGreaterThan(20.0);
});

it('leaves the builder as it was when a call is rejected', function () {
    $builder = Swisseph::crossings()->sun()->longitude(0.0)->after('2026-01-01');
    $forward = $builder->first();

    expect(fn () => $builder->before('2026-01-01'))->toThrow(InvalidArgumentException::class)
        ->and($builder->first()->julianDayUt)->toBe($forward->julianDayUt);

    $heliocentric = Swisseph::crossings()->heliocentric(PlanetBody::MARS)->longitude(0.0)->before('2026-01-01');
    $backward = $heliocentric->first();

    expect(fn () => $heliocentric->sun())->toThrow(InvalidArgumentException::class)
        ->and($heliocentric->first()->julianDayUt)->toBe($backward->julianDayUt);
});
