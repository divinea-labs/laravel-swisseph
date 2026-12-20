<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Enums\FixedStar;
use DivineaLabs\Swisseph\Enums\HeliacalEventType;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Section;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Exceptions\EphemerisFallbackException;
use DivineaLabs\Swisseph\Exceptions\HeliacalTargetNotSetException;
use DivineaLabs\Swisseph\Exceptions\InvalidLocationException;
use DivineaLabs\Swisseph\Exceptions\InvalidStepCountException;
use DivineaLabs\Swisseph\Exceptions\LocationNotSetException;
use DivineaLabs\Swisseph\Exceptions\UnsupportedEventBodyException;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Calendar;
use DivineaLabs\Swisseph\Support\Heliacal\HeliacalBuilder;
use Illuminate\Support\Facades\Log;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

function heliacalVenusFromWarsaw(): HeliacalBuilder
{
    return Swisseph::heliacal()->forBody(PlanetBody::VENUS)->location(52.2, 21.0, 100.0)->from('2026-01-01');
}

it('lists the synodic cycle of Venus: rising, morning last, evening first, setting', function () {
    $events = heliacalVenusFromWarsaw()->get();

    expect($events->count())->toBe(4)
        ->and(array_map(fn ($e) => $e->type, $events->all()))->toBe([
            HeliacalEventType::HELIACAL_RISING, HeliacalEventType::MORNING_LAST,
            HeliacalEventType::EVENING_FIRST, HeliacalEventType::HELIACAL_SETTING,
        ]);

    // swetest -hev -p3 -geopos21,52.2,100 -b1.1.2026: 2026/11/02 04:41:55.9 UT (2461346.69579), opt 04:56:15.9, end 05:17:59.9, dur 36.1 min
    $rising = $events->first();
    expect($rising->body)->toBe('Venus')
        ->and($rising->julianDay)->toEqualWithDelta(2461346.69579, 5e-6)
        ->and($rising->at->format('Y-m-d H:i:s'))->toBe('2026-11-02 04:41:55')
        ->and(abs(Calendar::julianDay($rising->at) - $rising->julianDay) * 86400)->toBeLessThan(1e-3)
        ->and($rising->optimumAt->format('Y-m-d H:i:s'))->toBe('2026-11-02 04:56:15')
        ->and($rising->endAt->format('Y-m-d H:i:s'))->toBe('2026-11-02 05:17:59')
        ->and($rising->durationMinutes)->toEqualWithDelta(36.1, 0.05)
        ->and($events->ofType(HeliacalEventType::HELIACAL_SETTING)[0]->at->format('Y-m-d H:i'))->toBe('2028-05-23 18:56');
});

it('names a fixed star as given', function () {
    $event = Swisseph::heliacal()->forStar(FixedStar::SIRIUS)->location(52.2, 21.0)->from('2026-01-01')->get()->first();

    expect($event?->body)->toBe('Sirius')
        ->and($event?->type)->toBe(HeliacalEventType::HELIACAL_RISING);
});

it('needs a location', function () {
    Swisseph::heliacal()->forBody(PlanetBody::VENUS)->get();
})->throws(LocationNotSetException::class);

it('needs a body or a star', function () {
    Swisseph::heliacal()->location(52.0, 21.0)->get();
})->throws(HeliacalTargetNotSetException::class);

it('validates the location', function () {
    Swisseph::heliacal()->location(91.0, 21.0);
})->throws(InvalidLocationException::class);

it('rejects a count below 1', function () {
    Swisseph::heliacal()->count(0);
})->throws(InvalidStepCountException::class);

it('rejects an empty star name', function () {
    Swisseph::heliacal()->forStar('  ');
})->throws(InvalidArgumentException::class);

it('rejects bodies the library has no heliacal events for', function (PlanetBody $body) {
    expect(fn () => Swisseph::heliacal()->forBody($body))->toThrow(UnsupportedEventBodyException::class);
})->with([PlanetBody::SUN, PlanetBody::PLUTO, PlanetBody::CHIRON, PlanetBody::EARTH, PlanetBody::MEAN_NODE, PlanetBody::ECL_NUT]);

it('leaks no library state into heliacal events, also from another heliacal request', function () {
    $alone = heliacalVenusFromWarsaw()->get()->toArray();

    Swisseph::positions()->at('2026-12-19 12:00:00')
        ->location(28.6139, 77.209, 216.0, 'Delhi')
        ->sidereal(Sidereal::LAHIRI)
        ->observer(ObserverPosition::TOPOCENTRIC)
        ->houses(HouseSystems::WHOLE_SIGN)
        ->with(Section::HORIZONTAL, Section::HOUSE_POSITION)
        ->get();
    // another place, atmosphere and optics first: the library keeps caches between calls
    Swisseph::heliacal()->forStar(FixedStar::SIRIUS)->location(30.0, 31.2, 20.0)->from('2026-01-01')
        ->atmosphere(1000.0, 30.0, 20.0, 10.0)->withOptics(30.0, 1.0, true, 7.0, 50.0, 0.8)->get();

    expect(heliacalVenusFromWarsaw()->get()->toArray())->toEqual($alone);
});

it('throws on an ephemeris fallback when configured to', function () {
    $empty = sys_get_temp_dir().'/swisseph-empty-'.getmypid();
    @mkdir($empty);
    config()->set('swisseph.ephemeris_dir', $empty);
    config()->set('swisseph.on_ephemeris_fallback', 'throw');

    heliacalVenusFromWarsaw()->get();
})->throws(EphemerisFallbackException::class, 'sepl_18.se1');

it('reports no fallback when every file is there, nor with the Moshier ephemeris', function () {
    Log::spy();

    heliacalVenusFromWarsaw()->get();
    heliacalVenusFromWarsaw()->options(new CalculationOptions(EphemerisKind::MOSHIER))->get();

    Log::shouldNotHaveReceived('warning');
});

it('defaults humidity and visual range when only pressure and temperature are given', function () {
    $short = heliacalVenusFromWarsaw()->atmosphere(pressureHpa: 1000.0, temperatureC: 5.0)->get()->toArray();
    $full = heliacalVenusFromWarsaw()->atmosphere(pressureHpa: 1000.0, temperatureC: 5.0, humidityPercent: 40.0, visualRangeKm: 0.0)->get()->toArray();

    expect($short)->toEqual($full);
});

it('rejects an atmosphere outside physical ranges', function (array $args, string $message) {
    expect(fn () => Swisseph::heliacal()->atmosphere(...$args))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'negative pressure' => [[-1.0, 15.0], 'pressure'],
    'below absolute zero' => [[1013.25, -300.0], 'Temperature'],
    'humidity over 100' => [[1013.25, 15.0, 101.0], 'humidity'],
    'negative visual range' => [[1013.25, 15.0, 40.0, -1.0], 'visual range'],
    'not finite' => [[NAN, 15.0], 'pressure'],
]);

it('has no withAtmosphere() any more', function () {
    expect(method_exists(HeliacalBuilder::class, 'withAtmosphere'))->toBeFalse();
});
