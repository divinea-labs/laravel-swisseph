<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Section;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Exceptions\EphemerisFallbackException;
use DivineaLabs\Swisseph\Exceptions\OrbitalElementsBodyNotSetException;
use DivineaLabs\Swisseph\Exceptions\UnsupportedEventBodyException;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Calendar;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

it('computes the osculating elements of Mars at an instant (UT)', function () {
    $elements = Swisseph::orbitalElements()->forBody(PlanetBody::MARS)->from('2026-12-19 12:30:00')->get();

    // swetest -orbel -p4 -b19.12.2026 -ut12:30:00
    expect($elements->body)->toBe(PlanetBody::MARS)
        ->and($elements->semiAxis)->toEqualWithDelta(1.523791, 5e-7)
        ->and($elements->eccentricity)->toEqualWithDelta(0.093378, 5e-7)
        ->and($elements->inclination)->toEqualWithDelta(1.847422, 5e-7)
        ->and($elements->meanLongitude)->toEqualWithDelta(116.664673, 5e-7)
        ->and($elements->timePericenterJd)->toEqualWithDelta(2461125.886208, 5e-7)
        ->and($elements->synodicCycleDays)->toEqualWithDelta(779.851400, 5e-7);
});

it('gives the time of pericenter as a UT instant', function () {
    $elements = Swisseph::orbitalElements()->forBody(PlanetBody::MARS)->from('2026-12-19 12:30:00')->get();

    // the Julian day is TT (26.03.2026, 09:16:08.4 TT); ΔT is about 69 s
    $seconds = ($elements->timePericenterJd - Calendar::julianDay($elements->timePericenterAt)) * 86400;
    expect($elements->timePericenterAt->format('Y-m-d H:i'))->toBe('2026-03-26 09:14')
        ->and($seconds)->toBeGreaterThan(68.0)->toBeLessThan(70.0);
});

it('computes the orbital elements of Chiron, not of the Moon', function () {
    $elements = Swisseph::orbitalElements()->forBody(PlanetBody::CHIRON)->from('2024-01-01')->get();

    expect($elements->body)->toBe(PlanetBody::CHIRON)
        ->and($elements->semiAxis)->toBeGreaterThan(13.0)->toBeLessThan(14.5);
});

it('needs a body', function () {
    Swisseph::orbitalElements()->from('2026-01-01')->get();
})->throws(OrbitalElementsBodyNotSetException::class);

it('rejects points without an orbit', function (PlanetBody $body) {
    expect(fn () => Swisseph::orbitalElements()->forBody($body))->toThrow(UnsupportedEventBodyException::class);
})->with([
    PlanetBody::SUN, PlanetBody::ECL_NUT, PlanetBody::NPLANETS, PlanetBody::MEAN_NODE, PlanetBody::TRUE_NODE,
    PlanetBody::MEAN_APOG, PlanetBody::OSCU_APOG, PlanetBody::INTP_APOG, PlanetBody::INTP_PERG,
]);

it('leaks no library state into orbital elements', function () {
    $request = fn () => Swisseph::orbitalElements()->forBody(PlanetBody::MARS)->from('2026-12-19')->get()->toArray();
    $alone = $request();

    Swisseph::positions()->at('2026-12-19 12:00:00')
        ->location(28.6139, 77.209, 216.0, 'Delhi')
        ->sidereal(Sidereal::LAHIRI)
        ->observer(ObserverPosition::TOPOCENTRIC)
        ->houses(HouseSystems::WHOLE_SIGN)
        ->with(Section::HORIZONTAL, Section::HOUSE_POSITION)
        ->get();

    expect($request())->toEqual($alone);
});

it('throws on an ephemeris fallback when configured to', function () {
    $empty = sys_get_temp_dir().'/swisseph-empty-'.getmypid();
    @mkdir($empty);
    config()->set('swisseph.ephemeris_dir', $empty);
    config()->set('swisseph.on_ephemeris_fallback', 'throw');

    Swisseph::orbitalElements()->forBody(PlanetBody::MARS)->from('2026-12-19')->get();
})->throws(EphemerisFallbackException::class, 'sepl_18.se1');
