<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\HouseCalls;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\SwissEph;

const HOUSE_CALLS_JD = 2460311.0; // 2024-01-01 12:00 UT

function houseCallsLibrary(): SwissEph
{
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());

    return (new Library)->swe();
}

it('reports the requested system when the library computes it', function () {
    $h = HouseCalls::houses(houseCallsLibrary(), HOUSE_CALLS_JD, C::SEFLG_SWIEPH, new GeoPosition(52.0, 21.0), HouseSystems::KOCH);

    expect($h['rc'])->toBeGreaterThanOrEqual(0)
        ->and($h['used'])->toBe(HouseSystems::KOCH);
});

it('reports Porphyry when the library cannot compute the system at the latitude', function (HouseSystems $system) {
    $swe = houseCallsLibrary();
    $h = HouseCalls::houses($swe, HOUSE_CALLS_JD, C::SEFLG_SWIEPH, new GeoPosition(69.6496, 18.96), $system);
    $porphyry = HouseCalls::houses($swe, HOUSE_CALLS_JD, C::SEFLG_SWIEPH, new GeoPosition(69.6496, 18.96), HouseSystems::PORPHYRY);

    expect($h['rc'])->toBeLessThan(0)
        ->and($h['error'])->toContain('Porphyry')
        ->and($h['used'])->toBe(HouseSystems::PORPHYRY)
        ->and($h['cusps'])->toBe($porphyry['cusps']);
})->with([HouseSystems::PLACIDUS, HouseSystems::KOCH]);

it('gives the obliquity and nutation of the date whatever the position bits', function () {
    $swe = houseCallsLibrary();
    $date = HouseCalls::eclipticNutation($swe, HOUSE_CALLS_JD, C::SEFLG_SWIEPH);

    expect(HouseCalls::eclipticNutation($swe, HOUSE_CALLS_JD, C::SEFLG_SWIEPH | C::SEFLG_SIDEREAL | C::SEFLG_J2000 | C::SEFLG_TOPOCTR))->toBe($date)
        ->and($date[0])->not->toBe($date[1])
        ->and($date[2])->not->toBe(0.0);
});

it('gives the mean obliquity and no nutation without nutation', function () {
    $swe = houseCallsLibrary();
    [, $mean] = HouseCalls::eclipticNutation($swe, HOUSE_CALLS_JD, C::SEFLG_SWIEPH);

    expect(HouseCalls::eclipticNutation($swe, HOUSE_CALLS_JD, C::SEFLG_SWIEPH | C::SEFLG_NONUT))->toBe([$mean, $mean, 0.0, 0.0]);
});
