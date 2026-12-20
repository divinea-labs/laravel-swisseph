<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\AstroTimeFrame;
use DivineaLabs\Swisseph\Data\AstroTimeSeries;
use DivineaLabs\Swisseph\Data\Frame\Angles;
use DivineaLabs\Swisseph\Data\Frame\BodyPosition;
use DivineaLabs\Swisseph\Data\Frame\BodyRef;
use DivineaLabs\Swisseph\Data\Frame\CartesianCoordinates;
use DivineaLabs\Swisseph\Data\Frame\EclipticCoordinates;
use DivineaLabs\Swisseph\Data\Frame\EquatorialCoordinates;
use DivineaLabs\Swisseph\Data\Frame\FrameContext;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Data\Frame\HorizontalCoordinates;
use DivineaLabs\Swisseph\Data\Frame\HouseCusps;
use DivineaLabs\Swisseph\Data\Frame\NodesApsides;
use DivineaLabs\Swisseph\Data\Frame\Obliquity;
use DivineaLabs\Swisseph\Data\Frame\Phenomena;
use DivineaLabs\Swisseph\Enums\BodyKind;
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\ZodiacSign;
use DivineaLabs\Swisseph\Exceptions\InvalidHouseCuspException;

function frameTestEcl(float $lon = 10.0, float $speed = 1.0, float $dist = 1.0): EclipticCoordinates
{
    return new EclipticCoordinates($lon, 0.5, $dist, $speed, 0.1, 0.0);
}

function frameTestFrame(array $bodies, ?HouseCusps $houses = null, ?Carbon $at = null): AstroTimeFrame
{
    return new AstroTimeFrame(
        at: $at ?? Carbon::parse('2026-01-02 12:00:00', 'UTC'),
        julianDayUt: 2461043.0,
        julianDayEt: 2461043.0008,
        deltaT: 69.2,
        location: new GeoPosition(52.0, 21.0, 100.0, 'Warsaw'),
        context: new FrameContext(ObserverPosition::TOPOCENTRIC, null, null, null, 258, EphemerisKind::SWISS),
        obliquity: new Obliquity(23.4, 23.43, 0.001, 0.002),
        siderealTime: 5.5,
        equationOfTime: -0.01,
        bodies: $bodies,
        houses: $houses,
    );
}

it('builds body keys for every kind', function () {
    expect(BodyRef::planet(PlanetBody::MEAN_NODE)->key())->toBe('mean_node')
        ->and(BodyRef::planet(PlanetBody::SUN)->key())->toBe('sun')
        ->and(BodyRef::star('Spica')->key())->toBe('star:Spica')
        ->and(BodyRef::asteroid(433)->key())->toBe('asteroid:433')
        ->and(BodyRef::planetaryMoon(9501)->key())->toBe('moon:9501');
});

it('derives sign, degree and retrograde from ecliptic coordinates', function () {
    $c = new EclipticCoordinates(359.5, 0.0, 1.0, -0.1, 0.0, 0.0);
    expect($c->sign())->toBe(ZodiacSign::PISCES)
        ->and($c->degreeInSign())->toBe(29.5)
        ->and($c->isRetrograde())->toBeTrue()
        ->and(frameTestEcl()->isRetrograde())->toBeFalse()
        ->and(ZodiacSign::fromLongitude(-10.0))->toBe(ZodiacSign::PISCES)
        ->and(ZodiacSign::fromLongitude(360.0))->toBe(ZodiacSign::ARIES);
});

it('converts distances', function () {
    expect(frameTestEcl(10.0, 1.0, 1.0)->distanceKm())->toEqualWithDelta(149597870.7, 1.0)
        ->and(frameTestEcl(10.0, 1.0, 63241.077)->distanceLightYears())->toEqualWithDelta(1.0, 0.001);
});

it('computes horizontal helpers and meridian distance', function () {
    $h = new HorizontalCoordinates(180.0, 30.0, 30.5);
    expect($h->zenithDistance())->toBe(60.0)
        ->and($h->isAboveHorizon())->toBeTrue()
        ->and((new HorizontalCoordinates(0.0, 0.1, -0.1))->isAboveHorizon())->toBeFalse();
    $eq = new EquatorialCoordinates(100.0, 20.0, 1.0, 0.0, 0.0, 0.0);
    expect($eq->meridianDistance(110.0))->toBe(10.0)
        ->and($eq->meridianDistance(90.0))->toBe(-10.0);
});

it('detects house system fallback and reads cusps 1-based', function () {
    $angles = new Angles(1, 2, 3, 4, 5, 6, 7, 8, []);
    $cusps = array_combine(range(1, 12), range(10.0, 120.0, 10.0));
    $h = new HouseCusps(HouseSystems::PLACIDUS, HouseSystems::PORPHYRY, $cusps, [], $angles);
    expect($h->fellBack())->toBeTrue()
        ->and($h->cusp(3))->toBe(30.0)
        ->and((new HouseCusps(HouseSystems::PLACIDUS, HouseSystems::PLACIDUS, $cusps, [], $angles))->fellBack())->toBeFalse();
});

it('finds bodies by enum or key', function () {
    $sun = new BodyPosition(BodyRef::planet(PlanetBody::SUN), frameTestEcl());
    $star = new BodyPosition(BodyRef::star('Spica'), frameTestEcl());
    $frame = frameTestFrame(['sun' => $sun, 'star:Spica' => $star]);
    expect($frame->body(PlanetBody::SUN))->toBe($sun)
        ->and($frame->body('star:Spica'))->toBe($star)
        ->and($frame->body(PlanetBody::MOON))->toBeNull();
});

it('toArray keeps floats exact and formats Carbon with microseconds', function () {
    $third = 1 / 3;
    $sun = new BodyPosition(BodyRef::planet(PlanetBody::SUN), frameTestEcl($third));
    $arr = frameTestFrame(['sun' => $sun])->toArray();
    expect($arr['bodies']['sun']['ecliptic']['longitude'])->toBe($third)
        ->and($arr['at'])->toBe('2026-01-02T12:00:00.000000+00:00')
        ->and($arr['bodies']['sun']['body']['key'])->toBe('sun')
        ->and($arr['houses'])->toBeNull();
});

it('series is iterable, countable and finds frames by instant', function () {
    $a = frameTestFrame([], null, Carbon::parse('2026-01-01 00:00:00', 'UTC'));
    $b = frameTestFrame([], null, Carbon::parse('2026-01-02 00:00:00', 'UTC'));
    $s = new AstroTimeSeries([$a, $b]);
    expect(count($s))->toBe(2)
        ->and($s->first())->toBe($a)
        ->and($s->last())->toBe($b)
        ->and($s->at(Carbon::parse('2026-01-02 00:00:00', 'UTC')))->toBe($b)
        ->and($s->at(Carbon::parse('2027-01-02', 'UTC')))->toBeNull()
        ->and(iterator_to_array($s))->toHaveCount(2)
        ->and($s->toArray())->toHaveCount(2);
});

it('pins the snake_case key set of a fully populated frame', function () {
    $e = frameTestEcl();
    $cart = ['x' => 1.0, 'y' => 2.0, 'z' => 3.0, 'dx' => 0.1, 'dy' => 0.2, 'dz' => 0.3];
    $body = new BodyPosition(
        BodyRef::planet(PlanetBody::SUN),
        $e,
        new EquatorialCoordinates(1.0, 2.0, 3.0, 0.1, 0.2, 0.3),
        new HorizontalCoordinates(1.0, 2.0, 3.0),
        new CartesianCoordinates($cart, $cart),
        4.5,
        new Phenomena(1.0, 2.0, 3.0, 4.0, 5.0),
        new NodesApsides($e, $e, $e, $e),
        7.0,
    );
    $cusps = array_combine(range(1, 12), range(10.0, 120.0, 10.0));
    $houses = new HouseCusps(HouseSystems::PLACIDUS, HouseSystems::PLACIDUS, $cusps, $cusps, new Angles(1, 2, 3, 4, 5, 6, 7, 8, []));
    $arr = frameTestFrame(['sun' => $body], $houses)->toArray();

    $coord = ['longitude', 'latitude', 'distance', 'longitude_speed', 'latitude_speed', 'distance_speed'];
    expect(array_keys($arr))->toBe(['at', 'julian_day_ut', 'julian_day_et', 'delta_t', 'location', 'context', 'obliquity', 'sidereal_time', 'equation_of_time', 'bodies', 'houses'])
        ->and(array_keys($arr['location']))->toBe(['latitude', 'longitude', 'elevation', 'place'])
        ->and(array_keys($arr['context']))->toBe(['observer', 'center', 'sidereal', 'ayanamsha', 'flags', 'ephemeris'])
        ->and(array_keys($arr['obliquity']))->toBe(['true', 'mean', 'nutation_longitude', 'nutation_obliquity'])
        ->and(array_keys($arr['bodies']['sun']))->toBe(['body', 'ecliptic', 'equatorial', 'horizontal', 'cartesian', 'house_position', 'phenomena', 'nodes', 'gauquelin_sector'])
        ->and(array_keys($arr['bodies']['sun']['body']))->toBe(['kind', 'id', 'name', 'key'])
        ->and(array_keys($arr['bodies']['sun']['ecliptic']))->toBe($coord)
        ->and(array_keys($arr['bodies']['sun']['equatorial']))->toBe(['right_ascension', 'declination', 'distance', 'right_ascension_speed', 'declination_speed', 'distance_speed'])
        ->and(array_keys($arr['bodies']['sun']['horizontal']))->toBe(['azimuth', 'true_altitude', 'apparent_altitude'])
        ->and(array_keys($arr['bodies']['sun']['cartesian']))->toBe(['ecliptic', 'equatorial'])
        ->and(array_keys($arr['bodies']['sun']['phenomena']))->toBe(['phase_angle', 'phase', 'elongation', 'apparent_diameter', 'magnitude'])
        ->and(array_keys($arr['bodies']['sun']['nodes']))->toBe(['ascending', 'descending', 'perihelion', 'aphelion'])
        ->and(array_keys($arr['bodies']['sun']['nodes']['ascending']))->toBe($coord)
        ->and(array_keys($arr['houses']))->toBe(['requested', 'used', 'cusps', 'cusp_speeds', 'angles'])
        ->and(array_keys($arr['houses']['angles']))->toBe(['ascendant', 'mc', 'armc', 'vertex', 'equatorial_ascendant', 'co_ascendant_koch', 'co_ascendant_munkasey', 'polar_ascendant', 'speeds']);
});

it('rejects a cusp number outside 1-12', function (int $n) {
    $cusps = array_combine(range(1, 12), range(10.0, 120.0, 10.0));
    (new HouseCusps(HouseSystems::PLACIDUS, HouseSystems::PLACIDUS, $cusps, [], new Angles(1, 2, 3, 4, 5, 6, 7, 8, [])))->cusp($n);
})->with([0, 13, -1])->throws(InvalidHouseCuspException::class, 'House cusp number must be between 1 and 12');

it('pins the toArray shape of the small value objects', function () {
    $angles = new Angles(1.0, 2.0, 3.0, 4.0, 5.0, 6.0, 7.0, 8.0, [0.5]);
    $cusps = array_combine(range(1, 12), range(10.0, 120.0, 10.0));
    $houses = new HouseCusps(HouseSystems::PLACIDUS, HouseSystems::PORPHYRY, $cusps, $cusps, $angles);

    expect((new Obliquity(23.4, 23.43, 0.001, 0.002))->toArray())->toBe(['true' => 23.4, 'mean' => 23.43, 'nutation_longitude' => 0.001, 'nutation_obliquity' => 0.002])
        ->and($angles->toArray())->toBe([
            'ascendant' => 1.0, 'mc' => 2.0, 'armc' => 3.0, 'vertex' => 4.0, 'equatorial_ascendant' => 5.0,
            'co_ascendant_koch' => 6.0, 'co_ascendant_munkasey' => 7.0, 'polar_ascendant' => 8.0, 'speeds' => [0.5],
        ])
        ->and($houses->toArray())->toBe(['requested' => 'P', 'used' => 'O', 'cusps' => $cusps, 'cusp_speeds' => $cusps, 'angles' => $angles->toArray()])
        ->and((new CartesianCoordinates(['x' => 1.0], ['x' => 2.0]))->toArray())->toBe(['ecliptic' => ['x' => 1.0], 'equatorial' => ['x' => 2.0]]);
});

it('keys a fictitious body by its lower-cased name', function () {
    $cupido = new BodyRef(BodyKind::FICTITIOUS, 40, 'CUPIDO');

    expect($cupido->key())->toBe('cupido')
        ->and($cupido->toArray())->toBe(['kind' => 'fictitious', 'id' => 40, 'name' => 'CUPIDO', 'key' => 'cupido'])
        ->and(frameTestFrame(['cupido' => new BodyPosition($cupido, frameTestEcl())])->body('cupido')?->body)->toBe($cupido);
});

it('serialises an empty series to an empty list', function () {
    $series = new AstroTimeSeries([]);

    expect($series->toArray())->toBe([])
        ->and($series->first())->toBeNull()
        ->and($series->last())->toBeNull()
        ->and(count($series))->toBe(0);
});
