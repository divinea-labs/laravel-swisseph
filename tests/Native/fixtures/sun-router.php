<?php

/*
 * Router for the php -S tests in PreloadTest: the cli-server SAPI restricts FFI like PHP-FPM
 * (ffi.enable=preload allows the FFI API only from preloaded code), the CLI does not.
 * Loads SWISSEPH_TEST_LIBRARY as the configured library (unless preloaded) and answers the Sun's longitude at J2000 as JSON, or the exception that stopped it.
 */

declare(strict_types=1);

use DivineaLabs\Swisseph\Native\Constants;
use DivineaLabs\Swisseph\Native\Loader;
use DivineaLabs\Swisseph\Native\SwissEph;

require dirname(__DIR__, 3).'/vendor/autoload.php';

header('Content-Type: application/json');

try {
    $swe = new SwissEph(Loader::load(getenv('SWISSEPH_TEST_LIBRARY') ?: null), (string) getenv('SWISSEPH_TEST_EPHE'));
    $sun = $swe->calcUt(2451545.0, Constants::SE_SUN, Constants::SEFLG_SWIEPH);
    echo json_encode(['preloaded' => Loader::preloaded(), 'longitude' => $sun['xx'][0], 'warning' => $sun['warning']]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e::class, 'message' => $e->getMessage()]);
}
