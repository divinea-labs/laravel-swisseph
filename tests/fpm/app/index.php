<?php

/*
 * The app tests/fpm/run.sh serves through PHP-FPM: a Laravel application (Testbench's skeleton from
 * the package's vendor/, copied to /srv/laravel by start.sh) with the package's service provider, answering the Sun's longitude through the
 * facade as JSON, or the exception that stopped it.
 */

declare(strict_types=1);

use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\Loader;
use DivineaLabs\Swisseph\SwissephServiceProvider;
use Orchestra\Testbench\Foundation\Application;

require '/pkg/vendor/autoload.php';

header('Content-Type: application/json');

try {
    Application::create(basePath: '/srv/laravel', options: ['extra' => ['providers' => [SwissephServiceProvider::class]]]);

    // /etc/swe-app/library stands for SWISSEPH_LIBRARY in the app's .env; without it the config
    // keeps env('SWISSEPH_LIBRARY') from the worker's environment, as in Laravel.
    $library = trim((string) file_get_contents('/etc/swe-app/library'));
    if ($library !== '') {
        config(['swisseph.library' => $library]);
    }
    config(['swisseph.ephemeris_dir' => '/ephe']);

    $frame = Swisseph::positions()->at('2026-12-20 11:00')->bodies(PlanetBody::SUN)->get();

    echo json_encode([
        'sun' => $frame->body(PlanetBody::SUN)->ecliptic->longitude,
        'preloaded' => Loader::preloaded(),
        'sapi' => PHP_SAPI,
        'ffi' => ini_get('ffi.enable'),
    ], JSON_UNESCAPED_SLASHES);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['error' => $e::class, 'message' => $e->getMessage()], JSON_UNESCAPED_SLASHES);
}
