<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native;

use DivineaLabs\Swisseph\Enums\EphemerisKind;

/**
 * The process's Swiss Ephemeris handle for the native services: loads the library once
 * (swisseph.library, or the scope native/preload.php preloaded) and, on every swe() call,
 * applies the configured ephe path, so each calculation starts from it. The JPL file
 * (swisseph.jpl_file) is applied only for a call that asks for the JPL ephemeris: setting it
 * closes every open file of the library, which Swiss and Moshier users never need.
 *
 * Container singleton: it holds only the FFI handle, nothing from a request (Octane, Horizon).
 * Both setters are no-ops when the value is already the library's current one (SwissEph
 * remembers it per process), so repeated JPL calls do not reopen files.
 */
class Library
{
    /** The Swiss Ephemeris release this package is built and tested against (native/build.sh). */
    public const PINNED_VERSION = '2.10.04';

    /** The JPL file when swisseph.jpl_file is not set. */
    public const DEFAULT_JPL_FILE = 'de441.eph';

    private ?SwissEph $swe = null;

    /**
     * The handle with the configured ephe path applied, and the configured JPL file when
     * $ephemeris is JPL. Throws FfiUnavailableException.
     */
    public function swe(?EphemerisKind $ephemeris = null): SwissEph
    {
        $this->swe ??= new SwissEph(Loader::load($this->libraryPath()));
        $this->swe->setEphePath(rtrim((string) config('swisseph.ephemeris_dir', ''), '/'));
        if ($ephemeris === EphemerisKind::JPL) {
            $this->swe->setJplFile(self::jplFile());
        }

        return $this->swe;
    }

    /**
     * Forgets the loaded handle: the next swe() loads swisseph.library again (swisseph:install,
     * after it pointed swisseph.library at a library it built). A preloaded scope still wins.
     */
    public function forget(): void
    {
        $this->swe = null;
    }

    /** The JPL file name (swisseph.jpl_file, env SWISSEPH_JPL_FILE) looked up in the ephe path. */
    public static function jplFile(): string
    {
        $file = config('swisseph.jpl_file', self::DEFAULT_JPL_FILE);

        return is_string($file) && $file !== '' ? $file : self::DEFAULT_JPL_FILE;
    }

    /** swe_version() of the loaded library. Throws FfiUnavailableException. */
    public function version(): string
    {
        return $this->swe()->version();
    }

    /**
     * Whether the library came from the preloaded scope (which wins over swisseph.library).
     * Throws FfiUnavailableException.
     */
    public function preloaded(): bool
    {
        $this->swe();

        return Loader::preloaded();
    }

    private function libraryPath(): ?string
    {
        $path = config('swisseph.library');

        return is_string($path) && $path !== '' ? $path : null;
    }
}
