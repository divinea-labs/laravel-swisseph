<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\EphemerisCheck;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\SwissEph;

function ephemerisCheckLibrary(string $epheDir): SwissEph
{
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', $epheDir);

    return (new Library)->swe();
}

it('sees no fallback when the library used the requested ephemeris, whatever the other bits', function () {
    expect(EphemerisCheck::fallback(['flags' => C::SEFLG_SWIEPH, 'warning' => null], C::SEFLG_SWIEPH | C::SEFLG_SPEED | C::SEFLG_SIDEREAL))->toBeNull();
});

it('gives the library warning of a fallback, trimmed', function () {
    expect(EphemerisCheck::fallback(['flags' => C::SEFLG_MOSEPH | C::SEFLG_SPEED, 'warning' => " sepl_18.se1 not found \n"], C::SEFLG_SWIEPH | C::SEFLG_SPEED))
        ->toBe('sepl_18.se1 not found');
});

it('names the ephemeris flags of a fallback without a warning', function (?string $warning) {
    expect(EphemerisCheck::fallback(['flags' => C::SEFLG_SWIEPH, 'warning' => $warning], C::SEFLG_JPLEPH))
        ->toBe('ephemeris flag '.C::SEFLG_SWIEPH.' used instead of '.C::SEFLG_JPLEPH);
})->with([null, '', '  ']);

it('probes the bodies at the dates until one falls back', function () {
    $swe = ephemerisCheckLibrary(sys_get_temp_dir().'/swisseph-no-such-dir');

    expect(EphemerisCheck::probe($swe, C::SEFLG_SWIEPH | C::SEFLG_SPEED, [2460311.0], [C::SE_SUN]))->toContain('not found');
});

it('finds no fallback with the files there, nor for the Moshier ephemeris', function () {
    $swe = ephemerisCheckLibrary(nativeEpheDir());

    expect(EphemerisCheck::probe($swe, C::SEFLG_SWIEPH, [2460311.0, 2460312.0], [C::SE_SUN, C::SE_MOON]))->toBeNull()
        ->and(EphemerisCheck::probe($swe, C::SEFLG_MOSEPH, [2460311.0], [C::SE_SUN]))->toBeNull()
        ->and(EphemerisCheck::probe($swe, C::SEFLG_SWIEPH, [], [C::SE_SUN]))->toBeNull();
});

it('skips a probe the library rejects', function () {
    $swe = ephemerisCheckLibrary(nativeEpheDir());

    // asteroid 999999 has no file: swe_calc_ut() returns an error, not a fallback
    expect(EphemerisCheck::probe($swe, C::SEFLG_SWIEPH, [2460311.0], [C::SE_AST_OFFSET + 999_999, C::SE_SUN]))->toBeNull();
});

it('sees the Moshier Moon the library substitutes under unchanged Swiss flags as a fallback to Moshier', function () {
    $result = ['flags' => C::SEFLG_SWIEPH | C::SEFLG_SPEED, 'warning' => "SwissEph file 'semo_18.se1' not found in PATH '/x/' \nusing Moshier eph. for moon; "];

    expect(EphemerisCheck::fallback($result, C::SEFLG_SWIEPH | C::SEFLG_SPEED))
        ->toBe("SwissEph file 'semo_18.se1' not found in PATH '/x/' \nusing Moshier eph. for moon;")
        ->and(EphemerisCheck::used($result))->toBe(C::SEFLG_MOSEPH)
        ->and(EphemerisCheck::used(['flags' => C::SEFLG_SWIEPH | C::SEFLG_SPEED, 'warning' => 'other']))->toBe(C::SEFLG_SWIEPH);
});

it('probes a Moon taken from Moshier when only the Moon file is missing, for the Moon and for the planets', function (int $body) {
    $swe = ephemerisCheckLibrary(epheDirWithoutMoon());

    expect(EphemerisCheck::probe($swe, C::SEFLG_SWIEPH | C::SEFLG_SPEED, [2460311.0], [$body]))
        ->toContain('semo_18.se1')->toContain('using Moshier eph. for moon');
})->with([C::SE_MOON, C::SE_SUN, C::SE_MARS]);

it('keeps the Moshier Moon warning when the library answers a repeated call from its cache', function () {
    $swe = ephemerisCheckLibrary(epheDirWithoutMoon());

    $first = $swe->calcUt(2460311.25, C::SE_MOON, C::SEFLG_SWIEPH | C::SEFLG_SPEED);
    $again = $swe->calcUt(2460311.25, C::SE_MOON, C::SEFLG_SWIEPH | C::SEFLG_SPEED);
    $other = $swe->calcUt(2460311.25, C::SE_MOON, C::SEFLG_SWIEPH | C::SEFLG_SPEED | C::SEFLG_EQUATORIAL);

    expect($first['warning'])->toContain('using Moshier eph. for moon')
        ->and($again['warning'])->toBe($first['warning'])
        ->and($other['warning'])->toBe($first['warning'])
        ->and($again['xx'])->toBe($first['xx']);
});

it('forgets the Moshier Moon once the ephe path changes', function () {
    $swe = ephemerisCheckLibrary(epheDirWithoutMoon());
    $swe->calcUt(2460311.25, C::SE_MOON, C::SEFLG_SWIEPH);
    $swe->setEphePath(nativeEpheDir());

    expect($swe->calcUt(2460311.25, C::SE_MOON, C::SEFLG_SWIEPH)['warning'])->toBeNull();
});

it('reads the Moshier Moon from its text or from the missing Moon file alone', function (string $warning, bool $moon) {
    expect(EphemerisCheck::isMoshierMoon($warning))->toBe($moon);
})->with([
    'full warning' => ["SwissEph file 'semo_18.se1' not found in PATH '/x/' \nusing Moshier eph. for moon; ", true],
    'no room for the text' => ["SwissEph file 'semo_18.se1' not found in PATH '/".str_repeat('x', 200)."/'", true],
    'planet file' => ["SwissEph file 'sepl_18.se1' not found in PATH '/x/' \nusing Moshier eph.; ", false],
    'asteroid file' => ["SwissEph file 'seas_18.se1' not found in PATH '/x/'", false],
    'other' => ['', false],
]);

it('does not lend the Moshier Moon warning to a call with other flags at the same date', function () {
    $swe = ephemerisCheckLibrary(epheDirWithoutMoon());
    $swe->setTopo(21.0, 52.0, 100.0);

    $geocentric = $swe->calcUt(2460311.25, C::SE_MOON, C::SEFLG_SWIEPH | C::SEFLG_SPEED);
    $topocentric = $swe->calcUt(2460311.25, C::SE_MOON, C::SEFLG_SWIEPH | C::SEFLG_SPEED | C::SEFLG_TOPOCTR);

    // the library computed the topocentric Moon anew and cleared serr: the frame checks the Moon itself
    expect($geocentric['warning'])->toContain('using Moshier eph. for moon')
        ->and($topocentric['warning'])->toBeNull();
});

it('forgets the Moshier Moon once the JPL file changes', function () {
    $swe = ephemerisCheckLibrary(epheDirWithoutMoon());
    $swe->calcUt(2460311.25, C::SE_MOON, C::SEFLG_SWIEPH);
    $memo = new ReflectionProperty(SwissEph::class, 'moonSubstitutions');
    expect($memo->getValue())->not->toBe([]);

    $swe->setJplFile('de-'.getmypid().'-'.random_int(0, PHP_INT_MAX).'.eph');

    expect($memo->getValue())->toBe([]);
});
