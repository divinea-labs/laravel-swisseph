<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Commands\CheckCommand;
use DivineaLabs\Swisseph\Native\Library;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\File;

beforeEach(function () {
    if (! extension_loaded('ffi')) {
        test()->fail('ext-ffi is required (composer.json): the check command tests cannot run without it');
    }
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

afterEach(function () {
    if (isset($this->completeEpheDir)) {
        File::deleteDirectory($this->completeEpheDir);
    }
});

/**
 * An ephemeris dir holding every file swisseph:check looks for (empty: the faked Library never
 * reads them), so a test of another check line passes on a machine without build/ephe (CI matrix).
 */
function checkCommandCompleteEpheDir(): void
{
    $dir = sys_get_temp_dir().'/swisseph-check-'.bin2hex(random_bytes(6));
    mkdir($dir);
    foreach (['sepl_18.se1', 'semo_18.se1', 'seas_18.se1', 'sefstars.txt', 'seasnam.txt', 'seorbel.txt'] as $file) {
        touch("{$dir}/{$file}");
    }
    config()->set('swisseph.ephemeris_dir', $dir);
    test()->completeEpheDir = $dir;
}

/** A Library that reports another swe_version() (and, optionally, a preloaded scope). */
function checkCommandLibraryReporting(string $version, bool $preloaded = false): Library
{
    return new class($version, $preloaded) extends Library
    {
        public function __construct(private readonly string $fakeVersion, private readonly bool $fakePreloaded) {}

        public function version(): string
        {
            return $this->fakeVersion;
        }

        public function preloaded(): bool
        {
            return $this->fakePreloaded;
        }
    };
}

it('reports a working setup: library, version, ephemeris files', function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());

    $this->artisan('swisseph:check')
        ->expectsOutputToContain('ext-ffi: loaded')
        ->expectsOutputToContain('Library: '.nativeLibraryPath())
        ->expectsOutputToContain('Swiss Ephemeris version: 2.10.04')
        ->expectsOutputToContain('sepl_18.se1: present')
        ->doesntExpectOutputToContain('engine')
        ->doesntExpectOutputToContain('swetest')
        ->doesntExpectOutputToContain('Expected')
        ->assertExitCode(0);
});

it('prints why the library cannot be loaded', function () {
    config()->set('swisseph.library', '/nonexistent/libswe.so');

    $this->artisan('swisseph:check')
        ->expectsOutputToContain('Swiss Ephemeris library not found: /nonexistent/libswe.so')
        ->assertExitCode(1);
});

it('prints why nothing can be loaded without a configured library', function () {
    config()->set('swisseph.library', null);

    $this->artisan('swisseph:check')
        ->expectsOutputToContain('Library: (none configured: preloaded scope only)')
        ->expectsOutputToContain('no library path is configured')
        ->assertExitCode(1);
});

it('warns when the library is not the pinned version', function () {
    checkCommandCompleteEpheDir();
    app()->instance(Library::class, checkCommandLibraryReporting('2.09.03'));

    $this->artisan('swisseph:check')
        ->expectsOutputToContain('Swiss Ephemeris version: 2.09.03')
        ->expectsOutputToContain('Expected 2.10.04')
        ->assertExitCode(0);
});

it('warns when a preloaded library wins over swisseph.library', function () {
    config()->set('swisseph.library', '/some/other/libswe.so');
    checkCommandCompleteEpheDir();
    app()->instance(Library::class, checkCommandLibraryReporting(Library::PINNED_VERSION, preloaded: true));

    $this->artisan('swisseph:check')
        ->expectsOutputToContain('Loaded from the preloaded scope')
        ->expectsOutputToContain('/some/other/libswe.so is not used')
        ->assertExitCode(0);
});

/** The command as a machine with the given php.ini FFI settings would run it. */
function checkCommandWithFfi(string $enable, bool $loaded = true): CheckCommand
{
    $command = new class($enable, $loaded) extends CheckCommand
    {
        public function __construct(private readonly string $fakeEnable, private readonly bool $fakeLoaded)
        {
            parent::__construct();
        }

        protected function ffiEnable(): string
        {
            return $this->fakeEnable;
        }

        protected function ffiLoaded(): bool
        {
            return $this->fakeLoaded;
        }
    };
    $command->setLaravel(app());
    app(Kernel::class)->registerCommand($command);

    return $command;
}

it('explains that ffi.enable=preload works in the CLI but needs opcache.preload under FPM', function () {
    checkCommandWithFfi('preload');
    checkCommandCompleteEpheDir();
    app()->instance(Library::class, checkCommandLibraryReporting(Library::PINNED_VERSION));

    $this->artisan('swisseph:check')
        ->expectsOutputToContain('ext-ffi: loaded, ffi.enable=preload')
        ->expectsOutputToContain('need opcache.preload of native/preload.php (or ffi.enable=1)')
        ->expectsOutputToContain('With opcache.preload_user (a root PHP-FPM master) PHP forbids native/preload.php to preload the library itself')
        ->assertExitCode(0);
});

it('adds no preload hint for any other ffi.enable', function (string $enable) {
    checkCommandWithFfi($enable);
    checkCommandCompleteEpheDir();
    app()->instance(Library::class, checkCommandLibraryReporting(Library::PINNED_VERSION));

    $this->artisan('swisseph:check')
        ->expectsOutputToContain("ffi.enable={$enable}")
        ->doesntExpectOutputToContain('opcache.preload')
        ->assertExitCode(0);
})->with(['1', '0']);

it('says when ext-ffi is not loaded', function () {
    checkCommandWithFfi('1', loaded: false);
    checkCommandCompleteEpheDir();
    app()->instance(Library::class, checkCommandLibraryReporting(Library::PINNED_VERSION));

    $this->artisan('swisseph:check')->expectsOutputToContain('ext-ffi: not loaded')->assertExitCode(0);
});

it('fails when the main ephemeris files are missing', function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', sys_get_temp_dir().'/swisseph-empty-'.getmypid());

    $this->artisan('swisseph:check')
        ->expectsOutputToContain('sepl_18.se1: missing')
        ->assertExitCode(1);
});

it('reports the star and asteroid name catalogues', function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());

    $this->artisan('swisseph:check')
        ->expectsOutputToContain('sefstars.txt: present')
        ->expectsOutputToContain('seasnam.txt: present')
        ->assertExitCode(0);
});

it('warns about missing catalogues without failing on them alone', function () {
    requireNativeLibrary();
    $dir = sys_get_temp_dir().'/swisseph-check-'.getmypid();
    @mkdir($dir);
    foreach (['sepl_18.se1', 'semo_18.se1', 'seas_18.se1'] as $file) {
        copy(nativeEpheDir().'/'.$file, "{$dir}/{$file}");
    }
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', $dir);

    try {
        $this->artisan('swisseph:check')
            ->expectsOutputToContain('sefstars.txt: missing (fixed stars cannot be computed')
            ->expectsOutputToContain('seasnam.txt: missing')
            ->assertExitCode(0);
    } finally {
        array_map('unlink', glob($dir.'/*') ?: []);
        rmdir($dir);
    }
});

it('says that stars and asteroids need their files with JPL too', function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris', 'jpl');

    $this->artisan('swisseph:check')
        ->expectsOutputToContain('JPL covers the planets and the Moon only')
        ->assertExitCode(1); // no JPL file in the test ephemeris dir
});

it('reports a mistyped config value as a failed check line instead of aborting', function (string $key, mixed $value, string $message) {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set($key, $value);

    $this->artisan('swisseph:check')
        ->expectsOutputToContain($message)
        ->expectsOutputToContain('Swiss Ephemeris version: 2.10.04') // the rest of the check still runs
        ->assertExitCode(1);
})->with([
    'fallback policy' => ['swisseph.on_ephemeris_fallback', 'thorw', 'Invalid configuration: Unknown swisseph.on_ephemeris_fallback'],
    'house system' => ['swisseph.default_house_system', 'ZZ', 'Invalid configuration: Unknown swisseph.default_house_system'],
    'ephemeris' => ['swisseph.ephemeris', 'swis', 'Invalid configuration: Unknown swisseph.ephemeris'],
]);

it('reports every invalid config value, not only the first', function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.on_ephemeris_fallback', 'thorw');
    config()->set('swisseph.default_house_system', 'ZZ');

    $this->artisan('swisseph:check')
        ->expectsOutputToContain('Unknown swisseph.on_ephemeris_fallback')
        ->expectsOutputToContain('Unknown swisseph.default_house_system')
        ->assertExitCode(1);
});

it('still checks the JPL file when only another config value is invalid', function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris', 'jpl');
    config()->set('swisseph.default_house_system', 'ZZ');

    $this->artisan('swisseph:check')
        ->expectsOutputToContain('Unknown swisseph.default_house_system')
        ->expectsOutputToContain('(the JPL ephemeris is configured')
        ->assertExitCode(1);
});

/** A copy of the main files of one century in a temp dir, with the named files left out. */
function checkCommandEpheDirWithout(array $without, array $extraCenturies = []): string
{
    $dir = sys_get_temp_dir().'/swisseph-check-'.getmypid().'-'.bin2hex(random_bytes(3));
    mkdir($dir);
    foreach (['sepl_18.se1', 'semo_18.se1', 'seas_18.se1', 'sefstars.txt', 'seasnam.txt'] as $file) {
        copy(nativeEpheDir().'/'.$file, "{$dir}/{$file}");
    }
    foreach ($extraCenturies as $file) {
        copy(nativeEpheDir().'/'.$file, "{$dir}/{$file}");
    }
    foreach ($without as $file) {
        @unlink("{$dir}/{$file}");
    }

    return $dir;
}

it('fails when a sepl file has no semo file next to it: the Moon would come from Moshier', function (string $sepl, string $semo) {
    requireNativeLibrary();
    $dir = checkCommandEpheDirWithout([$semo], [$sepl, $semo]);
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', $dir);

    try {
        $this->artisan('swisseph:check')
            ->expectsOutputToContain("{$semo}: missing next to {$sepl}")
            ->assertExitCode(1);
    } finally {
        File::deleteDirectory($dir);
    }
})->with([
    'another century' => ['sepl_06.se1', 'semo_06.se1'],
    'a negative-year century' => ['seplm06.se1', 'semom06.se1'],
]);

it('accepts sepl files that all have their semo file', function () {
    requireNativeLibrary();
    $dir = checkCommandEpheDirWithout([], ['sepl_06.se1', 'semo_06.se1']);
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', $dir);

    try {
        $this->artisan('swisseph:check')->doesntExpectOutputToContain('missing')->assertExitCode(0);
    } finally {
        File::deleteDirectory($dir);
    }
});
