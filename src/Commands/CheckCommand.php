<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Commands;

use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\FfiUnavailableException;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Positions\PositionsBuilder;
use Illuminate\Console\Command;
use InvalidArgumentException;

/** Reports whether this installation can compute: FFI, the library and its version, ephemeris files. */
class CheckCommand extends Command
{
    /** @var string */
    protected $signature = 'swisseph:check';

    /** @var string */
    protected $description = 'Check the Swiss Ephemeris setup (FFI, libswe.so, ephemeris files)';

    /** The files needed for 1800–2400 (planets, Moon, main asteroids). */
    private const MAIN_FILES = ['sepl_18.se1', 'semo_18.se1', 'seas_18.se1'];

    /** Catalogues needed only by some requests: a missing one is a warning, not a failure. */
    private const CATALOGUES = [
        'sefstars.txt' => 'fixed stars cannot be computed',
        'seasnam.txt' => 'asteroids have no names',
    ];

    public function handle(Library $library): int
    {
        $ffiEnable = $this->ffiEnable();
        $this->line('ext-ffi: '.($this->ffiLoaded() ? 'loaded' : 'not loaded').", ffi.enable={$ffiEnable}");
        if ($ffiEnable === 'preload') {
            $this->comment('  ffi.enable=preload: the CLI may load the library from swisseph.library, but PHP-FPM, '
                .'php artisan serve and every other non-CLI SAPI need opcache.preload of native/preload.php '
                .'(or ffi.enable=1): a check that passes here can still fail there.');
            $this->comment('  With opcache.preload_user (a root PHP-FPM master) PHP forbids native/preload.php to preload the '
                .'library itself: the workers then load swisseph.library, so set SWISSEPH_LIBRARY in .env (or preload '
                .'the library with ffi.preload).');
        }

        $ok = true;
        $options = null;
        // Separate tries: one mistyped value must not hide another, nor skip the JPL file check.
        try {
            $options = CalculationOptions::fromConfig();
        } catch (InvalidArgumentException $e) {
            $this->error('Invalid configuration: '.$e->getMessage());
            $ok = false;
        }
        try {
            PositionsBuilder::configuredHouseSystem();
        } catch (InvalidArgumentException $e) {
            $this->error('Invalid configuration: '.$e->getMessage());
            $ok = false;
        }

        $path = config('swisseph.library');
        $configured = is_string($path) && $path !== '' ? $path : null;
        $this->line('Library: '.($configured ?? '(none configured: preloaded scope only)'));

        try {
            $version = $library->version();
            $preloaded = $library->preloaded();
        } catch (FfiUnavailableException $e) {
            $this->error('Swiss Ephemeris unavailable: '.$e->getMessage());

            return self::FAILURE;
        }

        if ($preloaded) {
            $this->info('Loaded from the preloaded scope.');
            if ($configured !== null) {
                $this->warn("  The preloaded library wins: {$configured} is not used.");
            }
        }

        $this->info("Swiss Ephemeris version: {$version}");
        if ($version !== Library::PINNED_VERSION) {
            $this->warn('  Expected '.Library::PINNED_VERSION.', the version this package is built and tested against '
                .'(native/build.sh): results may differ.');
        }

        $dir = rtrim((string) config('swisseph.ephemeris_dir', ''), '/');
        $this->line("Ephemeris dir: {$dir}");
        foreach (self::MAIN_FILES as $file) {
            if (is_file("{$dir}/{$file}")) {
                $this->info("  {$file}: present");
            } else {
                $this->error("  {$file}: missing (calculations would fall back to the less precise Moshier ephemeris)");
                $ok = false;
            }
        }

        foreach ($this->planetFilesWithoutMoon($dir) as $sepl => $semo) {
            $this->error("  {$semo}: missing next to {$sepl} (the Moon would silently come from the less precise Moshier ephemeris)");
            $ok = false;
        }

        foreach (self::CATALOGUES as $file => $without) {
            if (is_file("{$dir}/{$file}")) {
                $this->info("  {$file}: present");
            } else {
                $this->warn("  {$file}: missing ({$without}; swisseph:install downloads it)");
            }
        }

        if ($options?->ephemeris === EphemerisKind::JPL) {
            $this->comment('  JPL covers the planets and the Moon only: asteroids and fixed stars still need their .se1 files and sefstars.txt.');
            $jplFile = Library::jplFile();
            if (is_file("{$dir}/{$jplFile}")) {
                $this->info("  {$jplFile}: present");
            } else {
                $this->error("  {$jplFile}: missing (the JPL ephemeris is configured; calculations would fall back to another ephemeris)");
                $ok = false;
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }

    /**
     * The planet files (sepl_NN / seplmNN) whose Moon file (semo_NN / semomNN) is absent, other than the
     * main century already reported above: sepl alone makes the library fall back for the Moon only.
     *
     * @return array<string, string> sepl file => missing semo file
     */
    private function planetFilesWithoutMoon(string $dir): array
    {
        $missing = [];
        foreach (is_dir($dir) ? scandir($dir) : [] as $entry) {
            if (preg_match('/^sepl(_|m)(\d+)\.se1$/', $entry, $m) !== 1) {
                continue;
            }
            $semo = "semo{$m[1]}{$m[2]}.se1";
            if ($semo !== 'semo_18.se1' && ! is_file("{$dir}/{$semo}")) {
                $missing[$entry] = $semo;
            }
        }

        return $missing;
    }

    /** The ffi.ini setting; overridable so tests cover each branch whatever the machine's php.ini says. */
    protected function ffiEnable(): string
    {
        return (string) ini_get('ffi.enable');
    }

    protected function ffiLoaded(): bool
    {
        return extension_loaded('ffi');
    }
}
