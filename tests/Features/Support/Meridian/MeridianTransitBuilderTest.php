<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\MeridianTransitData;
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Exceptions\InvalidLocationException;
use DivineaLabs\Swisseph\Exceptions\InvalidStepCountException;
use DivineaLabs\Swisseph\Exceptions\LocationNotSetException;
use DivineaLabs\Swisseph\Exceptions\UnsupportedEventBodyException;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Meridian\MeridianTransitBuilder;
use DivineaLabs\Swisseph\Tests\Support\SwetestOracle;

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

/** @param list<string> $extra */
function expectTransitsLikeOracle(array $transits, PlanetBody $body, string $from, string $geopos, array $extra = []): void
{
    // one row more: swetest prints "-" for an upper transit after the lower one it found first
    $expected = array_slice(array_values(array_filter(
        SwetestOracle::transits([SwetestOracle::bodyArgument($body), "geopos{$geopos}", 'b'.SwetestOracle::dateArgument(Carbon::parse($from, 'UTC')), 'ut'.Carbon::parse($from, 'UTC')->format('H:i:s'), 'n'.(count($transits) + 1), ...$extra]),
        fn (array $p) => $p['upper'] !== null,
    )), 0, count($transits));

    expect($expected)->toHaveCount(count($transits));
    foreach ($transits as $i => $t) {
        expect($t)->toBeInstanceOf(MeridianTransitData::class)
            ->and($t->body)->toBe($body)
            ->and($t->date)->toBe($t->upperTransitAt->format('Y-m-d'))
            ->and(SwetestOracle::secondsBetween($t->upperTransitAt, $expected[$i]['upper']))->toBeLessThanOrEqual(0.1)
            ->and(SwetestOracle::secondsBetween($t->lowerTransitAt, $expected[$i]['lower']))->toBeLessThanOrEqual(0.1);
    }
}

it('gives a fresh builder per call of the facade', function () {
    expect(Swisseph::meridianTransits())->toBeInstanceOf(MeridianTransitBuilder::class)->not->toBe(Swisseph::meridianTransits());
});

it('finds the upper and lower meridian transits like swetest', function () {
    $transits = Swisseph::meridianTransits()->forBody(PlanetBody::MOON)->location(52.2, 21.0, 100.0)->from('2026-01-01')->count(3)->get();

    expect($transits->count())->toBe(3);
    expectTransitsLikeOracle($transits->all(), PlanetBody::MOON, '2026-01-01', '21,52.2,100');
});

it('defaults to one transit of the Sun from now', function () {
    Carbon::setTestNow(Carbon::parse('2026-02-14 13:00', 'UTC'));

    $transits = Swisseph::meridianTransits()->location(52.2, 21.0)->get();

    expect($transits->count())->toBe(1)
        ->and($transits->first()->upperTransitAt->format('Y-m-d'))->toBe('2026-02-15');
    expectTransitsLikeOracle($transits->all(), PlanetBody::SUN, '2026-02-14 13:00', '21,52.2,0');
});

it('reads a Carbon instance in its own time zone', function () {
    $transits = Swisseph::meridianTransits()->location(52.2, 21.0)->from(Carbon::parse('2026-01-02 00:30', 'Europe/Warsaw'))->count(2)->get();

    expectTransitsLikeOracle($transits->all(), PlanetBody::SUN, '2026-01-01 23:30', '21,52.2,0');
});

it('returns count transits also when the search starts between an upper and a lower transit', function () {
    $transits = Swisseph::meridianTransits()->location(52.2, 21.0)->from('2026-01-01 18:00')->count(2)->get();

    expect($transits->count())->toBe(2)
        ->and($transits->first()->upperTransitAt->format('Y-m-d'))->toBe('2026-01-02');
    expectTransitsLikeOracle($transits->all(), PlanetBody::SUN, '2026-01-01 18:00', '21,52.2,0');
});

it('uses the ephemeris of the options', function () {
    $transits = Swisseph::meridianTransits()->forBody(PlanetBody::MARS)->location(52.2, 21.0)->from('2026-01-01')->count(2)
        ->options(new CalculationOptions(EphemerisKind::MOSHIER))->get();

    expectTransitsLikeOracle($transits->all(), PlanetBody::MARS, '2026-01-01', '21,52.2,0', ['emos']);
});

it('needs a location', function () {
    Swisseph::meridianTransits()->from('2026-01-01')->get();
})->throws(LocationNotSetException::class, 'Meridian transits need a location');

it('validates the location', function () {
    Swisseph::meridianTransits()->location(152.2, 21.0);
})->throws(InvalidLocationException::class, 'Latitude');

it('rejects a count below one', function (int $count) {
    Swisseph::meridianTransits()->count($count);
})->with([0, -3])->throws(InvalidStepCountException::class);

it('rejects bodies without a meridian transit for an observer on the Earth', function (PlanetBody $body) {
    Swisseph::meridianTransits()->forBody($body)->location(52.2, 21.0)->from('2026-01-01')->get();
})->with([PlanetBody::EARTH, PlanetBody::ECL_NUT, PlanetBody::NPLANETS])->throws(UnsupportedEventBodyException::class);
