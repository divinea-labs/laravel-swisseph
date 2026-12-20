<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native;

use FFI;
use FFI\Exception as FfiException;
use Throwable;

/**
 * Loads the Swiss Ephemeris C library through FFI.
 *
 * Order: a scope preloaded with {@see self::preload()} (opcache.preload, PHP-FPM)
 * or with ffi.preload wins; otherwise FFI::cdef() with an explicit library path (CLI, queue
 * workers, Octane, and PHP-FPM when nothing could be preloaded).
 * One FFI handle per library path is cached for the life of the process.
 */
final class Loader
{
    public const SCOPE = 'SWEPH';

    private const HEADER = __DIR__.'/sweph.h';

    /** @var array<string, FFI> */
    private static array $handles = [];

    public static function load(?string $libraryPath): FFI
    {
        if (! extension_loaded('ffi')) {
            throw new FfiUnavailableException('The FFI extension (ext-ffi) is not loaded.');
        }

        if (isset(self::$handles[self::SCOPE])) {
            return self::$handles[self::SCOPE];
        }

        try {
            return self::$handles[self::SCOPE] = FFI::scope(self::SCOPE);
        } catch (FfiException) {
            // Not preloaded: fall through to cdef().
        }

        if ($libraryPath === null || $libraryPath === '') {
            throw new FfiUnavailableException(
                'Swiss Ephemeris is not preloaded (scope "'.self::SCOPE.'") and no library path is configured (swisseph.library).'
                .(self::preloadUser() ? ' Under opcache.preload_user with a root PHP master, native/preload.php cannot preload the library (PHP forbids FFI::load() there):'
                    .' set swisseph.library (SWISSEPH_LIBRARY in .env), or preload it with ffi.preload.' : '')
            );
        }

        if (isset(self::$handles[$libraryPath])) {
            return self::$handles[$libraryPath];
        }

        if (! is_file($libraryPath)) {
            throw new FfiUnavailableException("Swiss Ephemeris library not found: {$libraryPath}");
        }

        try {
            return self::$handles[$libraryPath] = FFI::cdef(self::declarations(), $libraryPath);
        } catch (FfiException $e) {
            throw new FfiUnavailableException(
                "Cannot load Swiss Ephemeris library {$libraryPath}: {$e->getMessage()} (check ffi.enable: FFI::cdef() needs the CLI SAPI or ffi.enable=1; under ffi.enable=preload, load native/preload.php through opcache.preload)",
                previous: $e,
            );
        }
    }

    /** Whether load() returned the preloaded scope in this process (it then ignores the library path). */
    public static function preloaded(): bool
    {
        return isset(self::$handles[self::SCOPE]);
    }

    /**
     * Preloads the library as the scope load() prefers; call from an opcache.preload script.
     *
     * Never throws: a preload script that throws stops PHP-FPM from starting. Returns false when
     * the library cannot be preloaded, and load() then FFI::cdef()s swisseph.library per request
     * from the preloaded classes. With opcache.preload_user a root PHP master preloads in a child
     * process switched to that user, where PHP forbids FFI::load() ("Use ffi.preload instead"):
     * that refusal is expected and silent. Any other (ext-ffi not loaded in this SAPI, a library
     * that cannot be opened, ffi.enable=0) is a warning.
     */
    public static function preload(string $libraryPath): bool
    {
        $tmp = false;

        try {
            if (! extension_loaded('ffi')) {
                throw new FfiUnavailableException('The FFI extension (ext-ffi) is not loaded.');
            }
            $tmp = tempnam(sys_get_temp_dir(), 'sweph');
            if ($tmp === false) {
                throw new FfiUnavailableException('Cannot create a temporary file in '.sys_get_temp_dir().'.');
            }
            file_put_contents($tmp, str_replace('"libswe.so"', '"'.addslashes($libraryPath).'"', (string) file_get_contents(self::HEADER)));

            return FFI::load($tmp) !== null;
        } catch (Throwable $e) {
            if (! str_contains($e->getMessage(), 'opcache.preload_user')) {
                trigger_error("Swiss Ephemeris: cannot preload {$libraryPath}: {$e->getMessage()}", E_USER_WARNING);
            }

            return false;
        } finally {
            if ($tmp !== false) {
                @unlink($tmp);
            }
        }
    }

    /** Whether opcache.preload_user is set, under which a root master cannot FFI::load() at preload. */
    private static function preloadUser(): bool
    {
        return ((string) ini_get('opcache.preload_user')) !== '';
    }

    /** The header without the FFI_SCOPE / FFI_LIB defines, which FFI::cdef() rejects. */
    public static function declarations(): string
    {
        return (string) preg_replace('/^#define FFI_.*$/m', '', (string) file_get_contents(self::HEADER));
    }
}
