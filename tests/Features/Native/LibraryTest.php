<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Exceptions\EphemerisFallbackException;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\FfiUnavailableException;
use DivineaLabs\Swisseph\Native\Library;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    config()->set('swisseph.on_ephemeris_fallback', 'throw');
});

it('is one container instance, one loaded library', function () {
    expect(app(Library::class))->toBe(app(Library::class));
});

it('applies a changed swisseph.ephemeris_dir to the next calculation on the same instance', function () {
    $library = app(Library::class);
    $first = $library->swe();

    expect(fn () => Swisseph::positions()->at('2024-01-01 12:00:00')->get())->not->toThrow(EphemerisFallbackException::class);

    config()->set('swisseph.ephemeris_dir', sys_get_temp_dir().'/swisseph-no-such-dir');
    expect(fn () => Swisseph::positions()->at('2024-01-01 12:00:00')->get())->toThrow(EphemerisFallbackException::class);

    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    expect(fn () => Swisseph::positions()->at('2024-01-01 12:00:00')->get())->not->toThrow(EphemerisFallbackException::class)
        ->and($library->swe())->toBe($first); // never reloaded
});

it('keeps the loaded library when swisseph.library changes later', function () {
    $library = app(Library::class);
    $swe = $library->swe();

    config()->set('swisseph.library', '/nonexistent/libswe.so');

    expect($library->swe())->toBe($swe);
});

it('loads swisseph.library again after forget()', function () {
    $library = app(Library::class);
    $library->swe();

    config()->set('swisseph.library', '/nonexistent/libswe.so');
    $library->forget();

    expect(fn () => $library->swe())->toThrow(FfiUnavailableException::class, '/nonexistent/libswe.so');
});
