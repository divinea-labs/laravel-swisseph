<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\Events\EclipseCalls;
use DivineaLabs\Swisseph\Native\Library;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
});

function eclipseCallsIn(string $epheDir): EclipseCalls
{
    config()->set('swisseph.ephemeris_dir', $epheDir);

    return EclipseCalls::start(new Library, 1, null);
}

it('starts a search with no fallback and keeps none while the probes find the files', function () {
    $calls = eclipseCallsIn(nativeEpheDir());
    $calls->probe(2460311.0, [C::SE_SUN, C::SE_MOON]);

    expect($calls->fallback())->toBeNull();
});

it('keeps the first fallback a probe meets, not a later one or a later clean probe', function () {
    $calls = eclipseCallsIn(ciEpheSubset()); // 1800–2400 files only
    $calls->probe(2460311.0, [C::SE_SUN]);
    $calls->probe(2600000.0, [C::SE_SUN]); // 2406: sepl_24.se1 missing
    $calls->probe(2000000.0, [C::SE_SUN]); // 763: sepl_06.se1 missing
    $calls->probe(2460311.0, [C::SE_SUN]);

    expect($calls->fallback())->toContain('sepl_24.se1')->not->toContain('sepl_06');
});

it('notes the fallback of the Moon it computes for the place of a lunar eclipse', function () {
    $calls = eclipseCallsIn(ciEpheSubset());
    $calls->moonZenith(2600000.0);

    expect($calls->fallback())->toContain('_24.se1')->toContain('using Moshier');
});
