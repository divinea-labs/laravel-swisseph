<?php

declare(strict_types=1);

use Carbon\Carbon;
use Carbon\CarbonInterval;
use DivineaLabs\Swisseph\Data\AstroTimeFrame;
use DivineaLabs\Swisseph\Data\AstroTimeSeries;
use DivineaLabs\Swisseph\Enums\Asteroid;
use DivineaLabs\Swisseph\Enums\FixedStar;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Relation;
use DivineaLabs\Swisseph\Enums\Section;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Exceptions\CalculationFailedException;
use DivineaLabs\Swisseph\Exceptions\InvalidLocationException;
use DivineaLabs\Swisseph\Exceptions\InvalidPlanetBodyForPlanetocentricCalculationException;
use DivineaLabs\Swisseph\Exceptions\InvalidPlanetBodySelectionException;
use DivineaLabs\Swisseph\Exceptions\InvalidStepCountException;
use DivineaLabs\Swisseph\Exceptions\LocationNotSetException;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\Positions\PositionsRequest;
use DivineaLabs\Swisseph\Support\Calendar;
use DivineaLabs\Swisseph\Support\Positions\PositionsBuilder;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

function positionsBuilderNoon(): PositionsBuilder
{
    return Swisseph::positions()->at('2024-01-01 12:00:00');
}

function positionsBuilderWarsawNoon(): PositionsBuilder
{
    return positionsBuilderNoon()->location(52.2297, 21.0122, 100.0, 'Warsaw');
}

/** @return list<string> */
function positionsBuilderBodyKeys(AstroTimeFrame $frame): array
{
    return array_keys($frame->bodies);
}

/** @param iterable<AstroTimeFrame> $frames */
function positionsBuilderFrameTimes(iterable $frames): array
{
    $times = [];
    foreach ($frames as $frame) {
        $times[] = $frame->at->format('Y-m-d H:i:s');
    }

    return $times;
}

/*
 * Facade
 */

it('returns a fresh builder on each Swisseph::positions() call', function () {
    $a = Swisseph::positions()->at('2024-01-01 12:00:00')->bodies(PlanetBody::MOON)->sidereal(Sidereal::LAHIRI);
    $b = Swisseph::positions()->at('2024-01-01 12:00:00');

    expect($b)->toBeInstanceOf(PositionsBuilder::class)->not->toBe($a)
        ->and(positionsBuilderBodyKeys($b->get()))->toBe(array_map(fn ($r) => $r->key(), PositionsRequest::defaultBodies()))
        ->and($b->get()->context->sidereal)->toBeNull();
});

/*
 * Instant
 */

it('reads a date string in the given timezone and computes at its UTC instant', function () {
    $frame = Swisseph::positions()->at('2025-03-23 21:21:00', 'Europe/Warsaw')->get();

    expect($frame->at->format('Y-m-d H:i:s e'))->toBe('2025-03-23 20:21:00 UTC')
        ->and($frame->julianDayUt)->toBe(Calendar::julianDay(Carbon::parse('2025-03-23 20:21:00', 'UTC')));
});

it('reads a date string without a timezone as UTC', function () {
    expect(Swisseph::positions()->at('2024-01-01 12:00:00')->get()->julianDayUt)->toBe(2460311.0);
});

it('takes a Carbon instant in its own timezone', function () {
    $frame = Swisseph::positions()->at(Carbon::parse('2024-01-01 13:00:00', 'Europe/Warsaw'))->get();

    expect($frame->at->format('Y-m-d H:i:s e'))->toBe('2024-01-01 12:00:00 UTC');
});

it('keeps a Carbon instant whatever time zone is given with it', function () {
    $frame = Swisseph::positions()->at(Carbon::parse('2024-01-01 13:00:00', 'Europe/Warsaw'), 'America/New_York')->get();

    expect($frame->at->format('Y-m-d H:i:s e'))->toBe('2024-01-01 12:00:00 UTC');
});

it('computes at the current instant when no date is given', function () {
    Carbon::setTestNow(Carbon::parse('2024-01-01 12:00:00', 'UTC'));

    try {
        expect(Swisseph::positions()->get()->julianDayUt)->toBe(2460311.0);
    } finally {
        Carbon::setTestNow();
    }
});

/*
 * Location
 */

it('takes the location as latitude, longitude, elevation and place', function () {
    $frame = positionsBuilderWarsawNoon()->get();

    expect($frame->location?->toArray())->toBe(['latitude' => 52.2297, 'longitude' => 21.0122, 'elevation' => 100.0, 'place' => 'Warsaw'])
        ->and($frame->siderealTime)->not->toBeNull();
});

it('rejects a location with latitude and longitude swapped', function () {
    expect(fn () => positionsBuilderNoon()->location(21.0122, 252.2297))->toThrow(InvalidLocationException::class);
    expect(fn () => positionsBuilderNoon()->location(152.2297, 21.0122))->toThrow(InvalidLocationException::class);
});

it('has no location and no sidereal time unless one is set', function () {
    $frame = positionsBuilderNoon()->get();

    expect($frame->location)->toBeNull()->and($frame->siderealTime)->toBeNull();
});

/*
 * Bodies
 */

it('computes the default body set when no body is selected', function () {
    expect(positionsBuilderBodyKeys(positionsBuilderNoon()->get()))->toBe(array_map(fn ($r) => $r->key(), PositionsRequest::defaultBodies()));
});

it('computes the selected planets, stars, asteroids and planetary moons in call order, once each', function () {
    $frame = positionsBuilderNoon()
        ->bodies(PlanetBody::SUN, PlanetBody::MOON)
        ->stars(FixedStar::SPICA, ' Algol ')
        ->asteroids(Asteroid::EROS, 16)
        ->planetaryMoons(9501)
        ->bodies(PlanetBody::SUN, PlanetBody::CHIRON)
        ->asteroids(433)
        ->get();

    expect(positionsBuilderBodyKeys($frame))->toBe(['sun', 'moon', 'star:Spica', 'star:Algol', 'asteroid:433', 'asteroid:16', 'moon:9501', 'chiron']);
});

it('computes the same star from a FixedStar case and its catalog name', function () {
    expect(positionsBuilderNoon()->stars(FixedStar::SIRIUS)->get()->bodies['star:Sirius']->toArray())
        ->toBe(positionsBuilderNoon()->stars('Sirius')->get()->bodies['star:Sirius']->toArray());
});

it('computes the same asteroid from an Asteroid case and its MPC number', function () {
    expect(positionsBuilderNoon()->asteroids(Asteroid::EROS)->get()->toArray())->toBe(positionsBuilderNoon()->asteroids(433)->get()->toArray());
});

it('rejects empty star names and non-positive asteroid or moon numbers', function (Closure $select) {
    expect(fn () => $select(positionsBuilderNoon()))->toThrow(InvalidPlanetBodySelectionException::class);
})->with([
    'empty star' => [fn (PositionsBuilder $b) => $b->stars('  ')],
    'asteroid 0' => [fn (PositionsBuilder $b) => $b->asteroids(0)],
    'negative asteroid' => [fn (PositionsBuilder $b) => $b->asteroids(-433)],
    'moon 0' => [fn (PositionsBuilder $b) => $b->planetaryMoons(0)],
]);

it('passes the library message of a body it cannot compute', function (Closure $select, string $message) {
    expect(fn () => $select(positionsBuilderNoon())->get())->toThrow(CalculationFailedException::class, $message)
        ->and(fn () => $select(positionsBuilderNoon())->series(3, 1.0)->getSeries())->toThrow(CalculationFailedException::class, $message);
})->with([
    'unknown fixed star' => [fn (PositionsBuilder $b) => $b->stars('NoSuchStar'), 'NoSuchStar'],
    'missing asteroid file' => [fn (PositionsBuilder $b) => $b->asteroids(99999), "SwissEph file 'se99999s.se1' not found"],
]);

it('computes the interpolated apogee for every observer', function (ObserverPosition $observer) {
    $frame = positionsBuilderWarsawNoon()->bodies(PlanetBody::INTP_APOG)->observer($observer)->get();

    expect(positionsBuilderBodyKeys($frame))->toBe(['intp_apog']);
})->with([ObserverPosition::GEOCENTRIC, ObserverPosition::TOPOCENTRIC, ObserverPosition::HELIOCENTRIC, ObserverPosition::BARYCENTRIC]);

/*
 * Observer
 */

it('computes for the chosen observer', function (ObserverPosition $observer, int $flag) {
    $frame = positionsBuilderWarsawNoon()->bodies(PlanetBody::MOON)->observer($observer)->get();
    $geocentric = positionsBuilderWarsawNoon()->bodies(PlanetBody::MOON)->get();

    expect($frame->context->observer)->toBe($observer)
        ->and($frame->context->flags & $flag)->toBe($flag)
        ->and($frame->bodies['moon']->ecliptic->longitude)->not->toBe($geocentric->bodies['moon']->ecliptic->longitude);
})->with([
    'topocentric' => [ObserverPosition::TOPOCENTRIC, C::SEFLG_TOPOCTR],
    'heliocentric' => [ObserverPosition::HELIOCENTRIC, C::SEFLG_HELCTR],
    'barycentric' => [ObserverPosition::BARYCENTRIC, C::SEFLG_BARYCTR],
]);

it('computes planetocentric positions from the centre body', function () {
    $frame = positionsBuilderNoon()->bodies(PlanetBody::JUPITER)->observer(ObserverPosition::PLANETOCENTRIC, PlanetBody::MARS)->get();

    expect($frame->context->observer)->toBe(ObserverPosition::PLANETOCENTRIC)
        ->and($frame->context->center)->toBe(PlanetBody::MARS)
        ->and($frame->bodies['jupiter']->ecliptic->longitude)
        ->not->toBe(positionsBuilderNoon()->bodies(PlanetBody::JUPITER)->get()->bodies['jupiter']->ecliptic->longitude);
});

it('needs a centre body for the planetocentric observer only', function () {
    expect(fn () => positionsBuilderNoon()->observer(ObserverPosition::PLANETOCENTRIC))
        ->toThrow(InvalidPlanetBodyForPlanetocentricCalculationException::class)
        ->and(fn () => positionsBuilderNoon()->observer(ObserverPosition::HELIOCENTRIC, PlanetBody::MARS))
        ->toThrow(InvalidArgumentException::class, 'planetocentric');
});

/*
 * Zodiac
 */

it('computes sidereal positions in the chosen mode', function () {
    $tropical = positionsBuilderNoon()->bodies(PlanetBody::SUN)->get();
    $lahiri = positionsBuilderNoon()->bodies(PlanetBody::SUN)->sidereal(Sidereal::LAHIRI)->get();

    expect($lahiri->context->sidereal)->toBe(Sidereal::LAHIRI)
        ->and($lahiri->context->flags & C::SEFLG_SIDEREAL)->toBe(C::SEFLG_SIDEREAL)
        ->and($lahiri->context->ayanamsha)->toBeGreaterThan(24.0)->toBeLessThan(24.5)
        ->and($lahiri->bodies['sun']->ecliptic->longitude)
        ->toEqualWithDelta($tropical->bodies['sun']->ecliptic->longitude - $lahiri->context->ayanamsha, 1e-6);
});

it('computes a custom ayanamsha from its value at the reference date', function () {
    $frame = positionsBuilderNoon()->bodies(PlanetBody::SUN)->siderealCustom(2451545.0, 23.5)->get();

    expect($frame->context->sidereal)->toBeNull()
        ->and($frame->context->flags & C::SEFLG_SIDEREAL)->toBe(C::SEFLG_SIDEREAL)
        ->and($frame->context->ayanamsha)->toBeGreaterThan(23.5)->toBeLessThan(23.9);
});

it('keeps the zodiac of the last sidereal call', function () {
    $custom = positionsBuilderNoon()->bodies(PlanetBody::SUN)->siderealCustom(2451545.0, 23.5)->get();
    $lahiri = positionsBuilderNoon()->bodies(PlanetBody::SUN)->sidereal(Sidereal::LAHIRI)->get();

    expect(positionsBuilderNoon()->bodies(PlanetBody::SUN)->sidereal(Sidereal::LAHIRI)->siderealCustom(2451545.0, 23.5)->get()->toArray())
        ->toBe($custom->toArray())
        ->and(positionsBuilderNoon()->bodies(PlanetBody::SUN)->siderealCustom(2451545.0, 23.5)->sidereal(Sidereal::LAHIRI)->get()->toArray())
        ->toBe($lahiri->toArray());
});

/*
 * Sections, houses, atmosphere
 */

it('computes only the ecliptic section unless more are asked for', function () {
    $sun = positionsBuilderWarsawNoon()->bodies(PlanetBody::SUN)->get()->bodies['sun'];

    expect($sun->equatorial)->toBeNull()->and($sun->horizontal)->toBeNull()
        ->and($sun->cartesian)->toBeNull()->and($sun->housePosition)->toBeNull();
});

it('computes the requested sections', function () {
    $sun = positionsBuilderWarsawNoon()->bodies(PlanetBody::SUN)
        ->with(Section::EQUATORIAL, Section::HORIZONTAL)->with(Section::CARTESIAN, Section::EQUATORIAL)
        ->get()->bodies['sun'];

    expect($sun->equatorial)->not->toBeNull()
        ->and($sun->horizontal?->apparentAltitude)->toBeGreaterThan(0.0)
        ->and($sun->cartesian)->not->toBeNull()
        ->and($sun->housePosition)->toBeNull();
});

it('computes the houses of the given system and the body house positions', function () {
    $frame = positionsBuilderWarsawNoon()->bodies(PlanetBody::SUN)->houses(HouseSystems::KOCH)->with(Section::HOUSE_POSITION)->get();

    expect($frame->houses?->requested)->toBe(HouseSystems::KOCH)
        ->and($frame->houses?->used)->toBe(HouseSystems::KOCH)
        ->and($frame->bodies['sun']->housePosition)->toBeGreaterThanOrEqual(1.0)->toBeLessThan(13.0);
});

it('uses the configured house system when none is given', function () {
    config()->set('swisseph.default_house_system', HouseSystems::CAMPANUS);

    expect(positionsBuilderWarsawNoon()->houses()->get()->houses?->requested)->toBe(HouseSystems::CAMPANUS);
});

it('takes the configured house system as its letter, as SWISSEPH_HOUSESYSTEM gives it', function () {
    config()->set('swisseph.default_house_system', 'K');

    expect(positionsBuilderWarsawNoon()->houses()->get()->houses?->requested)->toBe(HouseSystems::KOCH);
});

it('rejects an unknown configured house system instead of using Placidus', function (mixed $value) {
    config()->set('swisseph.default_house_system', $value);

    positionsBuilderWarsawNoon()->houses();
})->with(['koch', 'K ', ''])->throws(InvalidArgumentException::class, 'Unknown swisseph.default_house_system');

it('reads SWISSEPH_HOUSESYSTEM as it is', function () {
    putenv('SWISSEPH_HOUSESYSTEM=koch');
    try {
        $config = require dirname(__DIR__, 3).'/config/swisseph.php';
    } finally {
        putenv('SWISSEPH_HOUSESYSTEM');
    }

    expect($config['default_house_system'])->toBe('koch');
});

it('falls back to Porphyry beyond the polar circle and still computes every body', function () {
    $frame = positionsBuilderNoon()->location(69.6496, 18.9553, 0.0, 'Tromsø')->houses(HouseSystems::PLACIDUS)->with(Section::HOUSE_POSITION)->get();

    expect($frame->houses?->requested)->toBe(HouseSystems::PLACIDUS)
        ->and($frame->houses?->used)->toBe(HouseSystems::PORPHYRY)
        ->and(positionsBuilderBodyKeys($frame))->toBe(array_map(fn ($r) => $r->key(), PositionsRequest::defaultBodies()))
        ->and($frame->bodies['sun']->housePosition)->not->toBeNull();
});

it('has no houses unless asked for', function () {
    expect(positionsBuilderWarsawNoon()->get()->houses)->toBeNull();
});

it('refracts the apparent altitude with the given atmosphere', function () {
    $standard = positionsBuilderWarsawNoon()->bodies(PlanetBody::SUN)->with(Section::HORIZONTAL)->get()->bodies['sun']->horizontal;
    $cold = positionsBuilderWarsawNoon()->bodies(PlanetBody::SUN)->with(Section::HORIZONTAL)->atmosphere(990.0, -5.0)
        ->get()->bodies['sun']->horizontal;

    expect($cold?->trueAltitude)->toBe($standard?->trueAltitude)
        ->and($cold?->apparentAltitude)->not->toBe($standard?->apparentAltitude);
});

it('rejects an atmosphere the refraction cannot use', function (float $pressure, float $temperature) {
    expect(fn () => positionsBuilderWarsawNoon()->atmosphere($pressure, $temperature))->toThrow(InvalidArgumentException::class);
})->with([
    'negative pressure' => [-1.0, 15.0],
    'pressure NaN' => [NAN, 15.0],
    'pressure infinite' => [INF, 15.0],
    'below absolute zero' => [1013.25, -274.0],
    'temperature NaN' => [1013.25, NAN],
    'temperature infinite' => [1013.25, INF],
    'temperature -infinite' => [1013.25, -INF],
    'pressure -infinite' => [-INF, 15.0],
]);

it('lets the library estimate the pressure from the elevation at 0 hPa', function () {
    $horizontal = fn (float $pressure) => positionsBuilderWarsawNoon()->bodies(PlanetBody::SUN)->with(Section::HORIZONTAL)
        ->atmosphere($pressure, 15.0)->get()->bodies['sun']->horizontal;
    $estimated = 1013.25 * (1 - 0.0065 * 100.0 / 288) ** 5.255; // swe_azalt() at Warsaw's 100 m

    expect($horizontal(0.0)?->apparentAltitude)->toEqualWithDelta($horizontal($estimated)?->apparentAltitude, 1e-12)
        ->and($horizontal(0.0)?->apparentAltitude)->toBeGreaterThan($horizontal(0.0)?->trueAltitude);
});

it('accepts absolute zero as the lower bound of the temperature', function () {
    // a physical bound only: what the library's refraction formula makes of it is not pinned
    expect(fn () => positionsBuilderWarsawNoon()->atmosphere(1013.25, -273.15))->not->toThrow(InvalidArgumentException::class);
});

/*
 * Relation, options
 */

it('relates positions to a reference body', function () {
    $absolute = positionsBuilderNoon()->bodies(PlanetBody::SUN, PlanetBody::MOON)->get();
    $difference = positionsBuilderNoon()->bodies(PlanetBody::SUN, PlanetBody::MOON)->relativeTo(PlanetBody::SUN, Relation::DIFFERENCE)->get();
    $midpoint = positionsBuilderNoon()->bodies(PlanetBody::MOON)->relativeTo(PlanetBody::SUN, Relation::MIDPOINT)->get();

    $sun = $absolute->bodies['sun']->ecliptic;
    $moon = $absolute->bodies['moon']->ecliptic;

    expect($difference->bodies['sun']->ecliptic->longitude)->toEqualWithDelta(0.0, 1e-9)
        ->and($difference->bodies['moon']->ecliptic->latitude)->toEqualWithDelta($moon->latitude - $sun->latitude, 1e-9)
        ->and($midpoint->bodies['moon']->ecliptic->latitude)->toEqualWithDelta(($moon->latitude + $sun->latitude) / 2, 1e-9);
});

it('computes with the given calculation options', function () {
    $frame = positionsBuilderNoon()->bodies(PlanetBody::SUN)->options(new CalculationOptions(truePositions: true, noNutation: true))->get();

    expect($frame->context->flags & (C::SEFLG_TRUEPOS | C::SEFLG_NONUT))->toBe(C::SEFLG_TRUEPOS | C::SEFLG_NONUT)
        ->and($frame->bodies['sun']->ecliptic->longitude)
        ->not->toBe(positionsBuilderNoon()->bodies(PlanetBody::SUN)->get()->bodies['sun']->ecliptic->longitude);
});

it('takes the calculation options from config by default', function () {
    config()->set('swisseph.calculation.true_positions', true);

    expect(positionsBuilderNoon()->bodies(PlanetBody::SUN)->get()->context->flags & C::SEFLG_TRUEPOS)->toBe(C::SEFLG_TRUEPOS);
});

/*
 * Validation
 */

it('needs a location for what depends on the place', function (Closure $request) {
    expect(fn () => $request(positionsBuilderNoon())->get())->toThrow(LocationNotSetException::class)
        ->and(fn () => $request(positionsBuilderNoon())->series(2, 1.0)->getSeries())->toThrow(LocationNotSetException::class)
        ->and(fn () => $request(positionsBuilderNoon())->series(2, 1.0)->cursor())->toThrow(LocationNotSetException::class);
})->with([
    'horizontal' => [fn (PositionsBuilder $b) => $b->with(Section::HORIZONTAL)],
    'house positions' => [fn (PositionsBuilder $b) => $b->houses(HouseSystems::PLACIDUS)->with(Section::HOUSE_POSITION)],
    'gauquelin sectors' => [fn (PositionsBuilder $b) => $b->with(Section::GAUQUELIN)],
    'houses' => [fn (PositionsBuilder $b) => $b->houses()],
    'topocentric' => [fn (PositionsBuilder $b) => $b->observer(ObserverPosition::TOPOCENTRIC)],
]);

it('needs houses for house positions', function () {
    expect(fn () => positionsBuilderWarsawNoon()->with(Section::HOUSE_POSITION)->get())
        ->toThrow(InvalidArgumentException::class, 'houses()');
});

it('rejects a series without frames', function (int $count) {
    expect(fn () => positionsBuilderNoon()->series($count, 1.0))->toThrow(InvalidStepCountException::class);
})->with([0, -1]);

it('rejects a step of variable length or no length', function (CarbonInterval|float $step) {
    expect(fn () => positionsBuilderNoon()->series(2, $step))->toThrow(InvalidArgumentException::class);
})->with([
    'months' => [CarbonInterval::months(1)],
    'years' => [CarbonInterval::years(1)],
    'NaN' => [NAN],
    'infinite' => [INF],
]);

it('rejects a step shorter than a microsecond for more than one frame', function (CarbonInterval|float $step) {
    expect(fn () => positionsBuilderNoon()->series(2, $step))->toThrow(InvalidArgumentException::class, 'step');
})->with([
    'days' => [0.0],
    'negative zero' => [-0.0],
    'interval' => [CarbonInterval::seconds(0)],
    'under half a microsecond' => [1e-12],
    'under half a microsecond back' => [-0.4e-6 / 86400],
    'half a microsecond' => [0.5e-6 / 86400],
    'just under a microsecond' => [0.999e-6 / 86400],
    'just under a microsecond back' => [-0.6e-6 / 86400],
]);

it('takes a step of a microsecond', function () {
    $frames = positionsBuilderNoon()->bodies(PlanetBody::SUN)->series(3, 1e-6 / 86400)->getSeries();

    expect(array_map(fn ($frame) => $frame->at->format('H:i:s.u'), iterator_to_array($frames)))
        ->toBe(['12:00:00.000000', '12:00:00.000001', '12:00:00.000002']);
});

it('takes a zero step for a single frame', function () {
    expect(positionsBuilderNoon()->bodies(PlanetBody::SUN)->series(1, 0.0)->getSeries())->toHaveCount(1);
});

/*
 * Series
 */

it('steps a series by a CarbonInterval or a number of days', function (CarbonInterval|float $step) {
    $series = Swisseph::positions()->at('2024-01-01 00:00:00')->bodies(PlanetBody::SUN)->series(3, $step)->getSeries();

    expect($series)->toBeInstanceOf(AstroTimeSeries::class)
        ->and(positionsBuilderFrameTimes($series))->toBe(['2024-01-01 00:00:00', '2024-01-01 12:00:00', '2024-01-02 00:00:00'])
        ->and($series->at(Carbon::parse('2024-01-01 12:00:00', 'UTC'))?->bodies)->toHaveKey('sun');
})->with([
    'interval' => [CarbonInterval::hours(12)],
    'days' => [0.5],
]);

it('steps back in time with a negative step', function () {
    $series = Swisseph::positions()->at('2024-01-02 00:00:00')->bodies(PlanetBody::SUN)
        ->series(2, CarbonInterval::days(1)->invert())->getSeries();

    expect(positionsBuilderFrameTimes($series))->toBe(['2024-01-02 00:00:00', '2024-01-01 00:00:00']);
});

it('computes a series of frames equal to the single frames', function () {
    $builder = fn () => positionsBuilderWarsawNoon()->bodies(PlanetBody::MOON)->sidereal(Sidereal::LAHIRI)->with(Section::EQUATORIAL)->houses();
    $series = $builder()->series(2, 1.0)->getSeries();

    expect($series->first()?->toArray())->toBe($builder()->get()->toArray())
        ->and($series->last()?->toArray())->toBe($builder()->at('2024-01-02 12:00:00')->get()->toArray());
});

it('gives get() the first instant and getSeries() one frame without series()', function () {
    expect(positionsBuilderNoon()->series(3, 1.0)->get()->at->format('Y-m-d H:i'))->toBe('2024-01-01 12:00')
        ->and(positionsBuilderNoon()->bodies(PlanetBody::SUN)->getSeries())->toHaveCount(1);
});

// Review Focus 4: frames stay in the proleptic Gregorian calendar, across 1582 and BCE.
it('dates series frames in the Gregorian calendar, also across 1582 and BCE', function (string $start) {
    $series = Swisseph::positions()->at($start)->bodies(PlanetBody::SUN)->series(2, -36600)->getSeries();

    expect(array_map(fn (AstroTimeFrame $f) => $f->at->format('Y-m-d H:i:s.u'), $series->frames))->toBe([
        Carbon::parse($start, 'UTC')->format('Y-m-d H:i:s.u'),
        Carbon::parse($start, 'UTC')->subDays(36600)->format('Y-m-d H:i:s.u'),
    ])->and($series->last()?->julianDayUt)->toBe(Calendar::julianDay(Carbon::parse($start, 'UTC')) - 36600);
})->with([
    'from after the reform' => ['1600-01-01 12:00:00'],
    'from before the reform' => ['1500-01-01 00:00:00'],
    'BCE' => ['-0500-01-01 03:04:05'],
]);

it('yields the frames of a series one at a time', function () {
    $cursor = Swisseph::positions()->at('2024-01-01 00:00:00')->bodies(PlanetBody::SUN)->series(3, 0.5)->cursor();

    expect($cursor)->toBeInstanceOf(Generator::class)
        ->and(positionsBuilderFrameTimes($cursor))->toBe(['2024-01-01 00:00:00', '2024-01-01 12:00:00', '2024-01-02 00:00:00']);
});

it('keeps memory flat while a long series is consumed through cursor()', function () {
    $cursor = Swisseph::positions()->at('2000-01-01 00:00:00')->bodies(PlanetBody::SUN)->series(20_000, 0.25)->cursor();
    gc_collect_cycles();
    memory_reset_peak_usage();
    $before = memory_get_peak_usage();

    $count = 0;
    foreach ($cursor as $frame) {
        $count++;
    }

    expect($count)->toBe(20_000)
        ->and(memory_get_peak_usage() - $before)->toBeLessThan(5 * 1024 * 1024);
});

it('stamps series frames exactly start + n·step in UTC, with fractions and before the epoch', function (string $start, float $step) {
    $frames = Swisseph::positions()->at($start)->bodies(PlanetBody::SUN)->series(4, $step)->getSeries()->frames;

    foreach ($frames as $n => $frame) {
        $expected = Carbon::parse($start, 'UTC')->addMicroseconds((int) round($n * $step * 86_400_000_000));
        expect($frame->at->format('Y-m-d H:i:s.u'))->toBe($expected->format('Y-m-d H:i:s.u'))
            ->and($frame->at->getTimezone()->getName())->toBe('UTC');
    }
})->with([
    'fraction, forward' => ['2024-01-01 12:00:00.250', 0.5],
    'before the epoch, forward' => ['1960-03-05 23:59:59.900', 1.0],
    'forward over the epoch' => ['1969-12-31 23:00:00.300', 0.025], // 36 min steps: the fast path starts at the third frame
    'backward over the epoch' => ['1970-01-02 00:00:00.100', -0.75],
]);
