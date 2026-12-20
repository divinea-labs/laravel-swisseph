<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\FfiUnavailableException;
use DivineaLabs\Swisseph\Native\Loader;
use DivineaLabs\Swisseph\Native\SwissEph;
use DivineaLabs\Swisseph\Native\SwissEphException;

beforeEach(function () {
    requireNativeLibrary();
    $this->swe = new SwissEph(Loader::load(nativeLibraryPath()), nativeEpheDir());
    $this->jd = $this->swe->julday(2026, 1, 1, 12.0);
});

it('reports the pinned library version', function () {
    expect($this->swe->version())->toBe('2.10.04');
});

it('converts calendar dates to julian days and back', function () {
    expect($this->jd)->toBe(2461042.0);
    expect($this->swe->revjul($this->jd))->toBe(['year' => 2026, 'month' => 1, 'day' => 1, 'hour' => 12.0]);
});

// Reference values from swetest; tolerances cover both the older local .se1 files and the
// v2.10.04 upstream ones (they differ by < 0.001"). Engine-vs-engine parity is checked
// separately at tighter tolerances on identical files.
it('computes the sun position like swetest', function () {
    $r = $this->swe->calcUt($this->jd, C::SE_SUN, C::SEFLG_SWIEPH | C::SEFLG_SPEED);

    expect($r['xx'][0])->toEqualWithDelta(281.0780221, 1e-6)
        ->and($r['xx'][1])->toEqualWithDelta(0.0001809, 1e-7)
        ->and($r['xx'][2])->toEqualWithDelta(0.983318479, 1e-8)
        ->and($r['xx'][3])->toEqualWithDelta(1.0188643, 1e-7)
        ->and($r['flags'] & C::SEFLG_SWIEPH)->toBe(C::SEFLG_SWIEPH)
        ->and($r['warning'])->toBeNull();
});

it('reports the ephemeris actually used when .se1 files are missing', function () {
    $swe = new SwissEph(Loader::load(nativeLibraryPath()), sys_get_temp_dir().'/swisseph-no-ephe-'.getmypid());
    $r = $swe->calcUt($this->jd, C::SE_SUN, C::SEFLG_SWIEPH);

    expect($r['flags'] & C::SEFLG_MOSEPH)->toBe(C::SEFLG_MOSEPH)
        ->and($r['warning'])->toContain('sepl_18.se1');
});

it('throws on invalid bodies', function () {
    $this->swe->calcUt($this->jd, 99999999, C::SEFLG_SWIEPH);
})->throws(SwissEphException::class);

it('computes fixed stars by name', function () {
    $r = $this->swe->fixstar2Ut('Sirius', $this->jd, C::SEFLG_SWIEPH);

    expect($r['xx'][0])->toEqualWithDelta(104.4490746, 1e-6)
        ->and($r['name'])->toStartWith('Sirius');
});

it('computes placidus houses like swetest', function () {
    $h = $this->swe->housesEx2WithFallback($this->jd, 0, 52.2297, 21.0122, 'P');

    expect($h['cusps'])->toHaveCount(12)
        ->and($h['cusps'][1])->toEqualWithDelta(63.6834368, 1e-6)
        ->and($h['cusps'][10])->toEqualWithDelta(299.9867833, 1e-6)
        ->and($h['ascmc'][C::SE_ASC])->toEqualWithDelta(63.6834368, 1e-6)
        ->and($h['ascmc'][C::SE_MC])->toEqualWithDelta(299.9867833, 1e-6);
});

it('returns 36 sectors for gauquelin houses', function () {
    expect($this->swe->housesEx2WithFallback($this->jd, 0, 52.2297, 21.0122, 'G')['cusps'])->toHaveCount(36);
});

it('names planets', function () {
    expect($this->swe->planetName(C::SE_MOON))->toBe('Moon');
});

it('keeps sidereal state explicit per call', function () {
    $this->swe->setSidMode(1);
    $sid = $this->swe->calcUt($this->jd, C::SE_SUN, C::SEFLG_SWIEPH | C::SEFLG_SIDEREAL)['xx'][0];
    $trop = $this->swe->calcUt($this->jd, C::SE_SUN, C::SEFLG_SWIEPH)['xx'][0];

    expect($trop - $sid)->toEqualWithDelta($this->swe->ayanamsaExUt($this->jd, C::SEFLG_SWIEPH), 1e-6);
});

it('fails clearly when the library cannot be loaded', function () {
    Loader::load('/nonexistent/libswe.so');
})->throws(FfiUnavailableException::class, '/nonexistent/libswe.so');

it('re-applies the ephe path after another instance changed the shared library state', function () {
    $other = new SwissEph(Loader::load(nativeLibraryPath()), sys_get_temp_dir().'/swisseph-no-ephe-'.getmypid());
    $this->swe->setEphePath(nativeEpheDir());

    expect($this->swe->calcUt($this->jd, C::SE_SUN, C::SEFLG_SWIEPH)['flags'] & SwissEph::EPHEMERIS_MASK)
        ->toBe(C::SEFLG_SWIEPH);
});

it('returns the phenomena of a body with the flags of the call', function () {
    $p = $this->swe->phenoUt($this->jd, C::SE_MARS, C::SEFLG_SWIEPH | C::SEFLG_SPEED);

    // swetest -b1.1.2026 -ut12 -p4 -f+-*/=: 1°30'17.1007, 0.999827576, 2°11'5.2413, 0°0'3.8779, 1.117m
    expect($p['attr'])->toHaveCount(5)
        ->and($p['attr'][0])->toEqualWithDelta(1 + 30 / 60 + 17.1007 / 3600, 1e-7)
        ->and($p['attr'][1])->toEqualWithDelta(0.999827576, 1e-9)
        ->and($p['attr'][4])->toEqualWithDelta(1.117, 5e-4)
        ->and($p['flags'] & SwissEph::EPHEMERIS_MASK)->toBe(C::SEFLG_SWIEPH)
        ->and($p['warning'])->toBeNull();
});

it('computes Gauquelin sectors of planets and fixed stars like swetest', function () {
    $warsaw = [21.0122, 52.2297, 0.0];
    $flags = C::SEFLG_SWIEPH | C::SEFLG_SPEED;

    // swetest -b1.1.2026 -ut12 -fPj -house21.0122,52.2297,G [-hsyG3] -p04 / -pf -xfSirius
    expect($this->swe->gauquelinSector($this->jd, C::SE_SUN, '', $flags, 0, $warsaw, 0.0, 0.0))->toEqualWithDelta(13.1866927, 1e-7)
        ->and($this->swe->gauquelinSector($this->jd, C::SE_MARS, '', $flags, 0, $warsaw, 0.0, 0.0))->toEqualWithDelta(12.8970165, 1e-7)
        ->and($this->swe->gauquelinSector($this->jd, C::SE_MARS, '', $flags, 3, $warsaw, 0.0, 0.0))->toEqualWithDelta(12.8272935, 1e-7)
        ->and($this->swe->gauquelinSector($this->jd, 0, 'Sirius', $flags, 0, $warsaw, 0.0, 0.0))->toEqualWithDelta(29.6416898, 1e-7);
});

it('returns no Gauquelin sector for a body with no rise or set', function () {
    // the Sun stays below the horizon at 78° N in midwinter
    expect($this->swe->gauquelinSector($this->jd, C::SE_SUN, '', C::SEFLG_SWIEPH, 2, [15.6, 78.2, 0.0], 0.0, 0.0))->toBeNull();
});

it('throws other Gauquelin sector errors with the library message', function () {
    $this->swe->gauquelinSector($this->jd, C::SE_SUN, '', C::SEFLG_SWIEPH, 9, [21.0, 52.0, 0.0], 0.0, 0.0);
})->throws(SwissEphException::class, 'invalid method: 9');

it('finds the next Sun and Moon crossing of a longitude', function () {
    $flags = C::SEFLG_SWIEPH;
    $sun = $this->swe->solcrossUt(0.0, $this->jd, $flags);
    $moon = $this->swe->mooncrossUt(123.4, $this->jd, $flags);

    expect($sun['jd'])->toBeGreaterThan($this->jd)->toBeLessThan($this->jd + 366)
        ->and(fmod($this->swe->calcUt($sun['jd'], C::SE_SUN, $flags)['xx'][0] + 180.0, 360.0) - 180.0)->toEqualWithDelta(0.0, 1e-6)
        ->and($sun['warning'])->toBeNull()
        ->and($moon['jd'])->toBeGreaterThan($this->jd)->toBeLessThan($this->jd + 28)
        ->and($this->swe->calcUt($moon['jd'], C::SE_MOON, $flags)['xx'][0])->toEqualWithDelta(123.4, 1e-6);
});

it('finds the next Moon node crossing with the Moon position there', function () {
    $r = $this->swe->mooncrossNodeUt($this->jd, C::SEFLG_SWIEPH);

    expect($r['jd'])->toBeGreaterThan($this->jd)->toBeLessThan($this->jd + 14)
        ->and(abs($r['latitude']))->toBeLessThan(1e-6)
        ->and($r['longitude'])->toEqualWithDelta($this->swe->calcUt($r['jd'], C::SE_MOON, C::SEFLG_SWIEPH)['xx'][0], 1e-6);
});

it('finds heliocentric crossings forwards and backwards', function () {
    $flags = C::SEFLG_SWIEPH;
    $after = $this->swe->helioCrossUt(C::SE_MARS, 0.0, $this->jd, $flags, 1);
    $before = $this->swe->helioCrossUt(C::SE_MARS, 0.0, $this->jd, $flags, -1);

    expect($after['jd'])->toBeGreaterThan($this->jd)
        ->and($before['jd'])->toBeLessThan($this->jd)
        ->and($after['jd'] - $before['jd'])->toEqualWithDelta(687.0, 2.0)
        ->and(fmod($this->swe->calcUt($after['jd'], C::SE_MARS, $flags | C::SEFLG_HELCTR)['xx'][0] + 180.0, 360.0) - 180.0)->toEqualWithDelta(0.0, 1e-6);
});

it('throws crossing errors with the library message', function (Closure $call, string $message) {
    expect(fn () => $call($this->swe))->toThrow(SwissEphException::class, $message);
})->with([
    'helio' => [fn (SwissEph $swe) => $swe->helioCrossUt(C::SE_MOON, 0.0, 2461042.0, C::SEFLG_SWIEPH, 1), 'not possible for object 1 = Moon'],
    // year 10000: beyond the Moshier ephemeris
    'sun' => [fn (SwissEph $swe) => $swe->solcrossUt(0.0, 5373484.5, C::SEFLG_MOSEPH), 'swe_solcross_ut: '],
    'moon' => [fn (SwissEph $swe) => $swe->mooncrossUt(0.0, 5373484.5, C::SEFLG_MOSEPH), 'swe_mooncross_ut: '],
    'node' => [fn (SwissEph $swe) => $swe->mooncrossNodeUt(5373484.5, C::SEFLG_MOSEPH), 'swe_mooncross_node_ut: '],
]);
