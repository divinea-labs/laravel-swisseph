<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\Frame\BodyRef;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\FixedStar;
use DivineaLabs\Swisseph\Enums\GauquelinMethod;
use DivineaLabs\Swisseph\Enums\NodesMethod;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Section;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\Positions\PositionsRequest;
use DivineaLabs\Swisseph\Native\Positions\PositionsService;
use DivineaLabs\Swisseph\Support\Calendar;
use DivineaLabs\Swisseph\Support\Positions\PositionsBuilder;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

function phenomenaNoon(): PositionsBuilder
{
    return Swisseph::positions()->at('2024-01-01 12:00:00');
}

function phenomenaJd(): float
{
    return Calendar::julianDay(Carbon::parse('2024-01-01 12:00', 'UTC'));
}

const PHENOMENA_FLAGS = C::SEFLG_SWIEPH | C::SEFLG_SPEED;

it('leaves phenomena, nodes and Gauquelin sectors empty unless asked for', function () {
    $mars = phenomenaNoon()->location(52.2297, 21.0122)->bodies(PlanetBody::MARS)->get()->body(PlanetBody::MARS);

    expect($mars->phenomena)->toBeNull()->and($mars->nodes)->toBeNull()->and($mars->gauquelinSector)->toBeNull();
});

it('computes the phenomena of a body with swe_pheno_ut', function () {
    $moon = phenomenaNoon()->bodies(PlanetBody::MOON)->with(Section::PHENOMENA)->get()->body(PlanetBody::MOON);
    $attr = app(Library::class)->swe()->phenoUt(phenomenaJd(), C::SE_MOON, PHENOMENA_FLAGS)['attr'];

    expect($moon->phenomena?->toArray())->toBe([
        'phase_angle' => $attr[0],
        'phase' => $attr[1],
        'elongation' => $attr[2],
        'apparent_diameter' => $attr[3],
        'magnitude' => $attr[4],
    ]);
});

it('computes the nodes and apsides with the chosen method, mean by default', function (?NodesMethod $method, int $bit) {
    $builder = phenomenaNoon()->bodies(PlanetBody::SATURN)->with(Section::NODES);
    $nodes = ($method !== null ? $builder->nodesMethod($method) : $builder)->get()->body(PlanetBody::SATURN)->nodes;
    $expected = app(Library::class)->swe()->nodApsUt(phenomenaJd(), C::SE_SATURN, PHENOMENA_FLAGS, $bit);
    $keys = ['longitude', 'latitude', 'distance', 'longitude_speed', 'latitude_speed', 'distance_speed'];

    expect($nodes?->toArray())->toBe([
        'ascending' => array_combine($keys, $expected['ascending']),
        'descending' => array_combine($keys, $expected['descending']),
        'perihelion' => array_combine($keys, $expected['perihelion']),
        'aphelion' => array_combine($keys, $expected['aphelion']),
    ]);
})->with([
    'default' => [null, C::SE_NODBIT_MEAN],
    'mean' => [NodesMethod::MEAN, C::SE_NODBIT_MEAN],
    'osculating' => [NodesMethod::OSCULATING, C::SE_NODBIT_OSCU],
    'osculating barycentric' => [NodesMethod::OSCULATING_BARYCENTRIC, C::SE_NODBIT_OSCU_BAR],
]);

it('maps the nodes methods to the library bits', function () {
    expect(NodesMethod::MEAN->value)->toBe(C::SE_NODBIT_MEAN)
        ->and(NodesMethod::OSCULATING->value)->toBe(C::SE_NODBIT_OSCU)
        ->and(NodesMethod::OSCULATING_BARYCENTRIC->value)->toBe(C::SE_NODBIT_OSCU_BAR)
        ->and(array_map(fn (GauquelinMethod $m) => $m->value, GauquelinMethod::cases()))->toBe([0, 1, 2, 3, 4, 5]);
});

it('computes the Gauquelin sector with the chosen method, from latitude and longitude by default', function (?GauquelinMethod $method, int $imeth) {
    $builder = phenomenaNoon()->location(52.2297, 21.0122, 100.0)->bodies(PlanetBody::MARS)->stars(FixedStar::SIRIUS)->with(Section::GAUQUELIN);
    $frame = ($method !== null ? $builder->gauquelinMethod($method) : $builder)->get();
    $swe = app(Library::class)->swe();
    $at = [21.0122, 52.2297, 100.0];

    expect($frame->body(PlanetBody::MARS)->gauquelinSector)
        ->toBe($swe->gauquelinSector(phenomenaJd(), C::SE_MARS, '', C::SEFLG_SWIEPH, $imeth, $at, 1013.25, 15.0))
        ->and($frame->bodies['star:'.FixedStar::SIRIUS->value]->gauquelinSector)
        ->toBe($swe->gauquelinSector(phenomenaJd(), 0, FixedStar::SIRIUS->value, C::SEFLG_SWIEPH, $imeth, $at, 1013.25, 15.0));
})->with([
    'default' => [null, 0],
    'without latitude' => [GauquelinMethod::WITHOUT_LATITUDE, 1],
    'disc centre rise and set' => [GauquelinMethod::RISE_SET_DISC_CENTER, 2],
    'refracted upper limb rise and set' => [GauquelinMethod::RISE_SET_UPPER_LIMB_REFRACTED, 5],
]);

it('refracts the rise and set of the Gauquelin sector with the given atmosphere, else the standard one', function () {
    $sector = fn (?array $atmosphere) => ($atmosphere !== null ? phenomenaNoon()->atmosphere(...$atmosphere) : phenomenaNoon())
        ->location(52.2297, 21.0122)->bodies(PlanetBody::MARS)->with(Section::GAUQUELIN)
        ->gauquelinMethod(GauquelinMethod::RISE_SET_DISC_CENTER_REFRACTED)->get()->body(PlanetBody::MARS)->gauquelinSector;

    // one default for the package: the HORIZONTAL one, 1013.25 hPa and 15 °C
    expect($sector(null))->toBe($sector([1013.25, 15.0]))
        ->and($sector([1013.25, 0.0]))->not->toBe($sector(null))
        ->and($sector([900.0, 30.0]))->not->toBe($sector(null));
});

it('fills the new sections in every frame of a series', function () {
    $frames = phenomenaNoon()->location(52.2297, 21.0122)->bodies(PlanetBody::MARS)
        ->with(Section::PHENOMENA, Section::NODES, Section::GAUQUELIN)->series(3, 1.0)->getSeries();

    foreach ($frames as $frame) {
        $mars = $frame->body(PlanetBody::MARS);
        expect($mars->phenomena)->not->toBeNull()->and($mars->nodes)->not->toBeNull()->and($mars->gauquelinSector)->not->toBeNull();
    }
    expect($frames->first()?->body(PlanetBody::MARS)->phenomena?->elongation)
        ->not->toBe($frames->last()?->body(PlanetBody::MARS)->phenomena?->elongation);
});

it('rejects phenomena of fixed stars and phenomena or nodes for a planetocentric observer', function (Closure $request, string $message) {
    expect(fn () => $request(phenomenaNoon())->get())->toThrow(InvalidArgumentException::class, $message)
        ->and(fn () => $request(phenomenaNoon())->series(2, 1.0)->cursor())->toThrow(InvalidArgumentException::class, $message);
})->with([
    'phenomena of a fixed star' => [
        fn (PositionsBuilder $b) => $b->bodies(PlanetBody::MARS)->stars(FixedStar::SIRIUS)->with(Section::PHENOMENA),
        'Phenomena are not available for '.FixedStar::SIRIUS->value,
    ],
    'phenomena for a planetocentric observer' => [
        fn (PositionsBuilder $b) => $b->bodies(PlanetBody::MARS)->observer(ObserverPosition::PLANETOCENTRIC, PlanetBody::JUPITER)->with(Section::PHENOMENA),
        'Phenomena are not available for a planetocentric observer',
    ],
    'nodes for a planetocentric observer' => [
        fn (PositionsBuilder $b) => $b->bodies(PlanetBody::MARS)->observer(ObserverPosition::PLANETOCENTRIC, PlanetBody::JUPITER)->with(Section::NODES),
        'Nodes and apsides are not available for a planetocentric observer',
    ],
]);

it('leaves the nodes empty for the bodies the library has none for, the default set included', function () {
    $frame = phenomenaNoon()->with(Section::NODES)->get();

    foreach (['mean_node', 'true_node', 'mean_apog'] as $key) {
        expect($frame->bodies[$key]->nodes)->toBeNull();
    }
    expect($frame->body(PlanetBody::MARS)->nodes)->not->toBeNull()
        ->and($frame->body(PlanetBody::MOON)->nodes)->not->toBeNull()
        ->and($frame->body(PlanetBody::SUN)->nodes)->not->toBeNull();

    $others = phenomenaNoon()->bodies(PlanetBody::OSCU_APOG, PlanetBody::INTP_APOG, PlanetBody::INTP_PERG, PlanetBody::CUPIDO)
        ->stars('Spica')->planetaryMoons(9501)->with(Section::NODES)->get();
    foreach ($others->bodies as $key => $body) {
        expect($body->nodes)->toBeNull("{$key} nodes");
    }
});

it('computes the nodes and apsides of asteroids and Chiron', function () {
    $frame = phenomenaNoon()->bodies(PlanetBody::CHIRON)->asteroids(433)->with(Section::NODES)->get();

    expect($frame->body(PlanetBody::CHIRON)->nodes)->not->toBeNull()
        ->and($frame->bodies['asteroid:433']->nodes)->not->toBeNull();
});

it('needs a location for Gauquelin sectors', function () {
    app(PositionsService::class)->frame(new PositionsRequest(
        at: Carbon::parse('2024-01-01 12:00', 'UTC'),
        bodies: [BodyRef::planet(PlanetBody::SUN)],
        sections: [Section::GAUQUELIN],
    ));
})->throws(InvalidArgumentException::class, 'Gauquelin sectors need a location.');

it('computes the Gauquelin sector from the horizon whatever the zodiac or reference frame', function (Closure $frame, GauquelinMethod $method) {
    $sector = fn (Closure $configure) => $configure(phenomenaNoon()->location(52.2297, 21.0122, 100.0)->bodies(PlanetBody::MARS))
        ->with(Section::GAUQUELIN)->gauquelinMethod($method)->get()->body(PlanetBody::MARS)->gauquelinSector;
    $tropical = $sector(fn (PositionsBuilder $b) => $b);

    expect($tropical)->not->toBeNull()
        ->and($sector($frame))->toBe($tropical);
})->with([
    'sidereal' => [fn (PositionsBuilder $b) => $b->sidereal(Sidereal::LAHIRI)],
    'custom ayanamsha' => [fn (PositionsBuilder $b) => $b->siderealCustom(2451545.0, 23.0)],
    'J2000' => [fn (PositionsBuilder $b) => $b->options(new CalculationOptions(j2000: true))],
    'ICRS' => [fn (PositionsBuilder $b) => $b->options(new CalculationOptions(icrs: true))],
])->with([GauquelinMethod::WITH_LATITUDE, GauquelinMethod::WITHOUT_LATITUDE]);

it('keeps the corrections the request asks for in the Gauquelin sector', function () {
    $sector = fn (CalculationOptions $options) => phenomenaNoon()->location(52.2297, 21.0122)->bodies(PlanetBody::MOON)
        ->options($options)->with(Section::GAUQUELIN)->get()->body(PlanetBody::MOON)->gauquelinSector;

    expect($sector(new CalculationOptions(truePositions: true, noAberration: true)))->not->toBe($sector(new CalculationOptions));
});

it('rejects Gauquelin sectors for an observer away from the Earth', function (ObserverPosition $observer, ?PlanetBody $center) {
    $builder = fn () => phenomenaNoon()->location(52.2297, 21.0122)->bodies(PlanetBody::MARS)->observer($observer, $center)->with(Section::GAUQUELIN);

    expect(fn () => $builder()->get())->toThrow(InvalidArgumentException::class, 'Gauquelin sectors are not available for a '.strtolower($observer->name).' observer.')
        ->and(fn () => $builder()->series(2, 1.0)->cursor())->toThrow(InvalidArgumentException::class, 'Gauquelin sectors are not available');
})->with([
    'heliocentric' => [ObserverPosition::HELIOCENTRIC, null],
    'barycentric' => [ObserverPosition::BARYCENTRIC, null],
    'planetocentric' => [ObserverPosition::PLANETOCENTRIC, PlanetBody::JUPITER],
]);

it('leaves the Gauquelin sector empty for a body with no rise or set and fills the others', function () {
    // Tromsø in midwinter: the Sun never rises, Mars never sets (swetest -hsyG2 prints 0 for both);
    // the Moon and Venus rise and set
    $frame = Swisseph::positions()->at('2024-12-21 12:00')->location(69.6496, 18.9553)
        ->bodies(PlanetBody::SUN, PlanetBody::MOON, PlanetBody::VENUS, PlanetBody::MARS)
        ->with(Section::GAUQUELIN)->gauquelinMethod(GauquelinMethod::RISE_SET_DISC_CENTER)->get();

    expect($frame->body(PlanetBody::SUN)->gauquelinSector)->toBeNull()
        ->and($frame->body(PlanetBody::MARS)->gauquelinSector)->toBeNull()
        ->and($frame->body(PlanetBody::MOON)->gauquelinSector)->toEqualWithDelta(20.7466512, 1e-7)
        ->and($frame->body(PlanetBody::VENUS)->gauquelinSector)->toEqualWithDelta(36.9843376, 1e-7);
});

it('serialises the new sections in snake case', function () {
    $mars = phenomenaNoon()->location(52.2297, 21.0122)->bodies(PlanetBody::MARS)
        ->with(Section::PHENOMENA, Section::NODES, Section::GAUQUELIN)->get()->body(PlanetBody::MARS)->toArray();

    expect(array_keys($mars['phenomena']))->toBe(['phase_angle', 'phase', 'elongation', 'apparent_diameter', 'magnitude'])
        ->and(array_keys($mars['nodes']))->toBe(['ascending', 'descending', 'perihelion', 'aphelion'])
        ->and($mars['gauquelin_sector'])->toBeFloat();
});

it('keeps the request defaults of the new settings', function () {
    $request = new PositionsRequest(at: Carbon::parse('2024-01-01', 'UTC'), bodies: []);

    expect($request->nodesMethod)->toBe(NodesMethod::MEAN)
        ->and($request->gauquelinMethod)->toBe(GauquelinMethod::WITH_LATITUDE);
});

it('computes Gauquelin sectors for a topocentric observer from the same place', function () {
    $location = new GeoPosition(52.2297, 21.0122, 100.0);
    $frame = app(PositionsService::class)->frame(new PositionsRequest(
        at: Carbon::parse('2024-01-01 12:00', 'UTC'),
        bodies: [BodyRef::planet(PlanetBody::MOON)],
        location: $location,
        observer: ObserverPosition::TOPOCENTRIC,
        sections: [Section::GAUQUELIN],
    ));

    expect($frame->body(PlanetBody::MOON)->gauquelinSector)->toBe(app(Library::class)->swe()->gauquelinSector(
        phenomenaJd(), C::SE_MOON, '', C::SEFLG_SWIEPH | C::SEFLG_TOPOCTR, 0, [21.0122, 52.2297, 100.0], 1013.25, 15.0,
    ));
});
