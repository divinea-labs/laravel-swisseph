<?php

/*
 * opcache.preload script for the Swiss Ephemeris FFI engine.
 *
 * php.ini (PHP-FPM):
 *   opcache.preload=/path/to/vendor/divinea-labs/laravel-swisseph/native/preload.php
 *   opcache.preload_user=www-data   ; only when the PHP master runs as root
 *
 * Under the default ffi.enable=preload this is the only way FFI is allowed
 * outside the CLI: PHP then lets only preloaded code call the FFI API
 * (FFI::scope(), FFI::cdef(), $ffi->new(), FFI::string(), …), so every class
 * that calls it is preloaded here, not just the library: Loader and SwissEph
 * (tests/ArchTest.php keeps the list complete). Neither has a parent class or
 * interface, so each links on its own. Restart PHP after updating the package:
 * preloaded code stays in memory until then.
 *
 * The library itself is optional here. It is preloaded from SWISSEPH_LIBRARY in
 * the environment of the PHP master (else /usr/local/lib/libswe.so, when
 * present), except under opcache.preload_user with a root master: PHP then
 * preloads in a child process where it forbids FFI::load(), so Loader::preload()
 * skips it. Without a preloaded library the preloaded classes FFI::cdef()
 * swisseph.library (Laravel's .env) per request, about 0.1 ms. To preload the
 * library under opcache.preload_user, use ffi.preload with a copy of
 * src/Native/sweph.h whose FFI_LIB names the library's absolute path; this
 * script is still needed for the classes.
 *
 * Kept free of Composer's autoloader on purpose: preloading vendor/autoload.php
 * pulls in framework files that cannot be linked at preload time.
 */

declare(strict_types=1);
use DivineaLabs\Swisseph\Native\Loader;

require_once __DIR__.'/../src/Native/FfiUnavailableException.php';
require_once __DIR__.'/../src/Native/Loader.php';
require_once __DIR__.'/../src/Native/SwissEph.php';

// Without SWISSEPH_LIBRARY the default path is preloaded only when it exists: the preloaded Loader
// can still FFI::cdef() swisseph.library (Laravel's .env) at runtime, so the master needs no
// variable then. A SWISSEPH_LIBRARY that does not load makes PHP warn at startup. Where PHP refuses
// FFI::load() (a root master with opcache.preload_user) Loader::preload() skips the library, so
// the start never fails.
$library = getenv('SWISSEPH_LIBRARY');
if ($library === false || $library === '') {
    $library = is_file('/usr/local/lib/libswe.so') ? '/usr/local/lib/libswe.so' : null;
}

if ($library !== null) {
    Loader::preload($library);
}
