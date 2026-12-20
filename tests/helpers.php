<?php

declare(strict_types=1);

/** Path to libswe.so used by native/parity tests (build it with native/build.sh). */
function nativeLibraryPath(): string
{
    return getenv('SWISSEPH_TEST_LIBRARY') ?: dirname(__DIR__).'/build/native/libswe.so';
}

/** Ephemeris directory with .se1 files used by native/parity tests. */
function nativeEpheDir(): string
{
    return getenv('SWISSEPH_TEST_EPHE') ?: dirname(__DIR__).'/build/ephe';
}

/** Path to the swetest built from the same pin as libswe.so. */
function nativeSwetestPath(): string
{
    return getenv('SWISSEPH_TEST_SWETEST') ?: dirname(__DIR__).'/build/native/swetest';
}

/** Skip the current test unless ext-ffi, libswe.so and the ephemeris files are available. */
function requireNativeLibrary(): void
{
    if (! extension_loaded('ffi')) {
        test()->markTestSkipped('ext-ffi is not loaded');
    }
    if (! is_file(nativeLibraryPath())) {
        test()->markTestSkipped('libswe.so not found at '.nativeLibraryPath().' (run native/build.sh --with-swetest)');
    }
    if (! is_file(nativeEpheDir().'/sepl_18.se1')) {
        test()->markTestSkipped('ephemeris files not found in '.nativeEpheDir());
    }
}

/**
 * Opts a test into an ephemeris fallback. TestCase makes a missing .se1 file throw, so a test run
 * never compares silent Moshier values; a test that exercises the fallback on purpose (a missing JPL
 * file, a missing Moon file, a date outside the CI subset) calls this. 'log' is the shipped default.
 */
function allowEphemerisFallback(string $policy = 'log'): void
{
    config()->set('swisseph.on_ephemeris_fallback', $policy);
}

/**
 * The CI ephemeris subset (1800–2400 files only): outside it both the library and swetest fall
 * back to the Moshier ephemeris, whatever build/ephe holds.
 */
function ciEpheSubset(): string
{
    $dir = sys_get_temp_dir().'/swisseph-ci-ephe-'.getmypid();
    if (! is_dir($dir)) {
        mkdir($dir);
        foreach (['sepl_18.se1', 'semo_18.se1', 'seas_18.se1', 'sefstars.txt', 'seorbel.txt', 'seasnam.txt'] as $file) {
            if (is_file(nativeEpheDir().'/'.$file)) {
                symlink(nativeEpheDir().'/'.$file, $dir.'/'.$file);
            }
        }
    }

    return $dir;
}

/**
 * A temp ephe dir with the planet file but not the Moon file (semo_18.se1), removed when the
 * test process ends. $minLength pads the directory name so the path has at least that many characters.
 */
function epheDirWithoutMoon(int $minLength = 0): string
{
    $dir = sys_get_temp_dir().'/swisseph-no-moon-'.getmypid().'-'.bin2hex(random_bytes(4));
    $dir .= str_repeat('x', max(0, $minLength - strlen($dir)));
    mkdir($dir);
    symlink(nativeEpheDir().'/sepl_18.se1', $dir.'/sepl_18.se1');
    register_shutdown_function(static function () use ($dir): void {
        @unlink($dir.'/sepl_18.se1');
        @rmdir($dir);
    });

    return $dir;
}
