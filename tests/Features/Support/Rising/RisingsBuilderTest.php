<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\RiseSetEvent;
use DivineaLabs\Swisseph\Data\RiseSetResult;
use DivineaLabs\Swisseph\Enums\DiscMode;
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\RiseSetEventType;
use DivineaLabs\Swisseph\Exceptions\InvalidLocationException;
use DivineaLabs\Swisseph\Exceptions\LocationNotSetException;
use DivineaLabs\Swisseph\Exceptions\RiseSetNotFoundException;
use DivineaLabs\Swisseph\Exceptions\UnsupportedEventBodyException;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Rising\RisingsBuilder;
use DivineaLabs\Swisseph\Tests\Support\SwetestOracle;

/*
 * RisingsBuilder: the rises and settings of a body during one day (a UTC day, or a local day in
 * a time zone), compared with swetest -rise run from the start of that day.
 */

beforeEach(function () {
    requireNativeLibrary();
    if (! is_file(nativeSwetestPath())) {
        $this->markTestSkipped('swetest not found at '.nativeSwetestPath().' (run native/build.sh --with-swetest)');
    }
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

afterEach(function () {
    Carbon::setTestNow();
});

function risingsWarsaw(): RisingsBuilder
{
    return Swisseph::risings()->at('2026-12-19')->location(52.2297, 21.0122, 100.0);
}

/**
 * The events swetest finds from $dayStart (UTC) whose date, in $timezone, is $date.
 *
 * @param  list<string>  $extra  swetest options (disc mode, norefrac, at…, emos)
 * @return list<array{type: 'rise'|'set', at: Carbon}>
 */
function risingsOracleDay(PlanetBody $body, Carbon $dayStart, string $date, string $timezone, float $lat, float $lon, float $elev, array $extra = ['discbottom']): array
{
    $events = SwetestOracle::riseSetEvents([
        SwetestOracle::bodyArgument($body), "geopos{$lon},{$lat},{$elev}",
        'b'.SwetestOracle::dateArgument($dayStart), 'ut'.$dayStart->format('H:i:s'), 'n3', ...$extra,
    ]);

    return array_values(array_filter($events, fn (array $e) => $e['at']->copy()->setTimezone($timezone)->format('Y-m-d') === $date));
}

/** @param list<array{type: 'rise'|'set', at: Carbon}> $expected */
function expectRisingsLikeOracle(RiseSetResult $result, array $expected): void
{
    expect(array_map(fn (RiseSetEvent $e) => $e->type->value, $result->events))->toBe(array_column($expected, 'type'));
    foreach ($expected as $i => $e) {
        $gap = SwetestOracle::secondsBetween($result->events[$i]->utcAt, $e['at']);
        expect($gap)->toBeLessThanOrEqual(0.1, "event {$i}");
    }
    expect($result->riseFound)->toBe(in_array('rise', array_column($expected, 'type'), true))
        ->and($result->setFound)->toBe(in_array('set', array_column($expected, 'type'), true));
}

it('gives a fresh builder per call of the facade', function () {
    expect(Swisseph::risings())->toBeInstanceOf(RisingsBuilder::class)->not->toBe(Swisseph::risings());
});

it('finds the rise and set of the Sun on a UTC day like swetest', function () {
    $result = risingsWarsaw()->get();

    expect($result->body)->toBe(PlanetBody::SUN)
        ->and($result->utcDate)->toBe('2026-12-19')
        ->and($result->localDate)->toBeNull()
        ->and($result->timezone)->toBeNull()
        ->and([$result->latitude, $result->longitude, $result->elevation])->toBe([52.2297, 21.0122, 100.0])
        ->and($result->discMode)->toBe(DiscMode::BOTTOM)
        ->and($result->rise()->localAt)->toBeNull()
        ->and($result->rise()->utcDate)->toBe('2026-12-19')
        ->and($result->dayLength()->totalHours)->toBeGreaterThan(7.0)->toBeLessThan(8.0);
    expectRisingsLikeOracle($result, risingsOracleDay(PlanetBody::SUN, Carbon::parse('2026-12-19', 'UTC'), '2026-12-19', 'UTC', 52.2297, 21.0122, 100.0));
});

it('finds every rise and set of the Moon on each day of a month like swetest', function () {
    $missing = 0;
    for ($day = Carbon::parse('2026-12-01', 'UTC'); $day->month === 12; $day->addDay()) {
        $result = Swisseph::risings()->at($day)->location(52.2297, 21.0122, 100.0)->body(PlanetBody::MOON)->get();
        $expected = risingsOracleDay(PlanetBody::MOON, $day, $day->format('Y-m-d'), 'UTC', 52.2297, 21.0122, 100.0);

        expectRisingsLikeOracle($result, $expected);
        $missing += count($expected) < 2 ? 1 : 0;
    }

    expect($missing)->toBeGreaterThan(0); // the Moon skips a rise or a set once a month
});

it('reads the day in a time zone and projects the events into it', function (string $date, string $timezone, PlanetBody $body, float $lat, float $lon, float $elev, DiscMode $disc) {
    $result = Swisseph::risings()->at($date, $timezone)->location($lat, $lon, $elev)->discMode($disc)->body($body)->get();
    $dayStart = Carbon::parse(substr($date, 0, 10), $timezone)->utc();

    expect($result->timezone)->toBe($timezone)
        ->and($result->localDate)->toBe(substr($date, 0, 10))
        ->and($result->utcDate)->toBe($dayStart->format('Y-m-d'))
        ->and($result->events)->not->toBeEmpty();
    foreach ($result->events as $event) {
        expect($event->localAt->getTimezone()->getName())->toBe($timezone)
            ->and($event->localDate)->toBe(substr($date, 0, 10))
            ->and($event->localAt->equalTo($event->utcAt))->toBeTrue();
    }
    expectRisingsLikeOracle($result, risingsOracleDay($body, $dayStart, substr($date, 0, 10), $timezone, $lat, $lon, $elev, [$disc->value]));
})->with([
    'New York' => ['2026-12-19', 'America/New_York', PlanetBody::SUN, 40.7484, -73.9857, 10.0, DiscMode::BOTTOM],
    'Tokyo, time of day ignored' => ['2026-07-04 15:00', 'Asia/Tokyo', PlanetBody::MOON, 35.6895, 139.6917, 0.0, DiscMode::BOTTOM],
    'Kolkata Hindu' => ['2026-03-01', 'Asia/Kolkata', PlanetBody::SUN, 22.5726, 88.3639, 0.0, DiscMode::HINDU],
    'Warsaw, day of the DST change' => ['2026-03-29', 'Europe/Warsaw', PlanetBody::MOON, 52.2297, 21.0122, 100.0, DiscMode::CENTER],
]);

it('treats the UTC time zone and no time zone alike', function () {
    $a = risingsWarsaw()->get();
    $b = Swisseph::risings()->at('2026-12-19 18:30', 'UTC')->location(52.2297, 21.0122, 100.0)->get();

    expect($b->toArray())->toEqual($a->toArray());
});

it('reads a Carbon instance in its own time zone for the day', function () {
    $result = Swisseph::risings()->at(Carbon::parse('2026-12-19 23:30', 'Europe/Warsaw'))->location(52.2297, 21.0122, 100.0)->get();

    // Mode A: the UTC day of the instant (22:30 UTC on the 19th)
    expect($result->utcDate)->toBe('2026-12-19');
});

it('defaults to today (UTC) and to the Sun', function () {
    Carbon::setTestNow(Carbon::parse('2026-02-14 12:00', 'UTC'));

    $builder = Swisseph::risings()->location(52.2297, 21.0122);

    expect($builder->get()->utcDate)->toBe('2026-02-14')
        ->and($builder->get()->body)->toBe(PlanetBody::SUN);
});

it('uses the body of body()', function () {
    expect(risingsWarsaw()->body(PlanetBody::MARS)->get()->body)->toBe(PlanetBody::MARS)
        ->and(risingsWarsaw()->body(PlanetBody::MARS)->body(PlanetBody::SATURN)->get()->body)->toBe(PlanetBody::SATURN);
});

it('reads a string with an explicit offset as an instant in the given time zone', function () {
    // 23:30 at UTC+05:00 is 19:30 in Warsaw on 19 December, and 18:30 UTC
    $local = Swisseph::risings()->at('2026-12-19T23:30:00+05:00', 'Europe/Warsaw')->location(52.2297, 21.0122)->get();
    $utc = Swisseph::risings()->at('2026-12-20T01:30:00+05:00')->location(52.2297, 21.0122)->get();

    expect($local->localDate)->toBe('2026-12-19')
        ->and($utc->utcDate)->toBe('2026-12-19');
});

it('has no 0.x setter names any more', function (string $method) {
    expect(method_exists(RisingsBuilder::class, $method))->toBeFalse();
})->with(['setRiseBody', 'setDateTime', 'setDiscMode', 'getRiseSetEvents', 'getSunEvents', 'getRiseSetEventsForBodies']);

it('computes several bodies at once', function () {
    $batch = risingsWarsaw()->getMany([PlanetBody::SUN, PlanetBody::MOON, PlanetBody::SATURN]);

    expect(array_keys($batch->results))->toBe([PlanetBody::SUN->value, PlanetBody::MOON->value, PlanetBody::SATURN->value])
        ->and($batch->forBody(PlanetBody::MOON)->toArray())->toEqual(risingsWarsaw()->body(PlanetBody::MOON)->get()->toArray())
        ->and($batch->forBody(PlanetBody::MARS))->toBeNull();
});

it('finds no rise or set of the Sun at Tromsø in December and throws in strict mode', function () {
    $tromso = fn () => Swisseph::risings()->at('2026-12-19')->location(69.6496, 18.9553);

    $result = $tromso()->get();

    expect($result->riseFound)->toBeFalse()
        ->and($result->setFound)->toBeFalse()
        ->and($result->events)->toBe([])
        ->and($result->dayLength())->toBeNull()
        ->and(fn () => $tromso()->get(strict: true))->toThrow(RiseSetNotFoundException::class, 'No rise/set found for Sun on UTC date 2026-12-19.')
        ->and(fn () => $tromso()->getMany([PlanetBody::MOON, PlanetBody::SUN], strict: true))->toThrow(RiseSetNotFoundException::class, 'Sun')
        ->and(fn () => Swisseph::risings()->at('2026-12-19', 'Europe/Oslo')->location(69.6496, 18.9553)->get(strict: true))
        ->toThrow(RiseSetNotFoundException::class, 'No rise/set found for Sun on 2026-12-19 in Europe/Oslo.');
});

it('applies refraction, the atmosphere and the ephemeris like swetest', function (Closure $configure, array $swetest) {
    $result = $configure(risingsWarsaw())->body(PlanetBody::MOON)->get();

    expectRisingsLikeOracle($result, risingsOracleDay(PlanetBody::MOON, Carbon::parse('2026-12-19', 'UTC'), '2026-12-19', 'UTC', 52.2297, 21.0122, 100.0, $swetest));
})->with([
    'no refraction' => [fn (RisingsBuilder $b) => $b->withoutRefraction(), ['discbottom', 'norefrac']],
    'atmosphere' => [fn (RisingsBuilder $b) => $b->atmosphere(980.5, -12.0), ['discbottom', 'at980.5,-12,40,0']],
    'disc centre' => [fn (RisingsBuilder $b) => $b->discMode(DiscMode::CENTER), ['disccenter']],
    'Moshier' => [fn (RisingsBuilder $b) => $b->options(new CalculationOptions(EphemerisKind::MOSHIER)), ['discbottom', 'emos']],
]);

it('moves the times when refraction or the atmosphere changes', function () {
    $rise = fn (RisingsBuilder $b) => $b->get()->rise()->utcAt;

    expect($rise(risingsWarsaw()->withoutRefraction())->greaterThan($rise(risingsWarsaw())))->toBeTrue()
        ->and($rise(risingsWarsaw()->atmosphere(1050.0, -30.0))->lessThan($rise(risingsWarsaw())))->toBeTrue();
});

it('needs a location', function () {
    Swisseph::risings()->at('2026-12-19')->get();
})->throws(LocationNotSetException::class, 'Rise and set times need a location');

it('validates the location', function () {
    Swisseph::risings()->location(21.0122, 252.2297);
})->throws(InvalidLocationException::class, 'Longitude');

it('rejects an atmosphere the library cannot use', function (float $pressure, float $temperature) {
    Swisseph::risings()->atmosphere($pressure, $temperature);
})->with([
    'negative pressure' => [-1.0, 15.0],
    'pressure NaN' => [NAN, 15.0],
    'below absolute zero' => [1013.25, -274.0],
    'temperature INF' => [1013.25, INF],
])->throws(InvalidArgumentException::class);

it('rejects bodies that cannot rise for an observer on the Earth', function (PlanetBody $body) {
    risingsWarsaw()->body($body)->get();
})->with([PlanetBody::EARTH, PlanetBody::ECL_NUT, PlanetBody::NPLANETS])->throws(UnsupportedEventBodyException::class);

it('lists the rise of a day before its set', function () {
    $events = risingsWarsaw()->get()->events;

    expect(array_map(fn (RiseSetEvent $e) => $e->type, $events))->toBe([RiseSetEventType::RISE, RiseSetEventType::SET]);
});

it('puts the latitude before the longitude in the result, as everywhere in 1.0', function () {
    $keys = array_keys(risingsWarsaw()->get()->toArray());

    expect(array_search('latitude', $keys, true))->toBeLessThan(array_search('longitude', $keys, true));
});
