<?php

/*
 * Positions benchmark: best of N runs for
 *   (a) one frame, 10 planets + Placidus houses (Warsaw)
 *   (b) series(365, 1 day) of the default 13 bodies
 *
 * Usage: php benchmarks/positions.php [runs=10] [--library=PATH] [--ephe=DIR]
 *
 * Works against both API generations, so the same file can be copied into a worktree of the
 * 0.x commit (4c373fb: swetest-line emulation over FFI, parsed to Data) to compare:
 * the builder method names are detected at runtime. Run it from the checkout being measured.
 * Not autoloaded; not part of the test suite.
 */

use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\PlanetBodySelection;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Support\Engine\EngineResolver;
use DivineaLabs\Swisseph\SwissephServiceProvider;
use Orchestra\Testbench\Foundation\Application as Testbench;
use Spatie\LaravelData\LaravelDataServiceProvider;

$root = getcwd();
require $root.'/vendor/autoload.php';

$runs = 10;
$library = $_SERVER['SWISSEPH_BENCH_LIBRARY'] ?? dirname(__DIR__).'/build/native/libswe.so';
$ephe = $_SERVER['SWISSEPH_BENCH_EPHE'] ?? dirname(__DIR__).'/build/ephe';
foreach (array_slice($argv, 1) as $arg) {
    if (str_starts_with($arg, '--library=')) {
        $library = substr($arg, 10);
    } elseif (str_starts_with($arg, '--ephe=')) {
        $ephe = substr($arg, 7);
    } elseif (ctype_digit($arg)) {
        $runs = (int) $arg;
    }
}

$basePath = sys_get_temp_dir().'/swisseph-bench-app';
is_dir($basePath.'/bootstrap/cache') || mkdir($basePath.'/bootstrap/cache', 0777, true);

$app = Testbench::create(
    basePath: $basePath,
    options: ['extra' => ['providers' => [SwissephServiceProvider::class, LaravelDataServiceProvider::class]]],
);
config()->set('swisseph.engine', 'ffi'); // 0.x only
config()->set('swisseph.library', $library);
config()->set('swisseph.ephemeris_dir', $ephe);
config()->set('swisseph.on_ephemeris_fallback', 'throw');
if (class_exists(EngineResolver::class)) { // 0.x; 1.0 reads the config through Native\Library
    app()->instance(EngineResolver::class, new EngineResolver);
}

$builder = fn () => Swisseph::positions();
$native = method_exists($builder(), 'series');

$planets = [PlanetBody::SUN, PlanetBody::MOON, PlanetBody::MERCURY, PlanetBody::VENUS, PlanetBody::MARS,
    PlanetBody::JUPITER, PlanetBody::SATURN, PlanetBody::URANUS, PlanetBody::NEPTUNE, PlanetBody::PLUTO];

$oneFrame = function () use ($native, $planets) {
    if ($native) {
        return Swisseph::positions()->at('2024-01-01 12:00:00')->location(52.2297, 21.0122, 100.0)
            ->bodies(...$planets)->houses(HouseSystems::PLACIDUS)->get();
    }
    // 0.x: swetest -p0123456789 plus Placidus houses
    $ten = array_map(fn ($c) => PlanetBodySelection::from((string) $c), range(0, 9));

    return Swisseph::positions()->setDateTime('2024-01-01 12:00:00')->setLocation(21.0122, 52.2297, 'Warsaw', 100.0)
        ->selectBodies($ten)->withHouses(HouseSystems::PLACIDUS)->get();
};

$series = function () use ($native) {
    if ($native) {
        return Swisseph::positions()->at('2024-01-01 12:00:00')->series(365, 1.0)->getSeries();
    }

    return Swisseph::positions()->setDateTime('2024-01-01 12:00:00')->steps(365, '1')->getSeries();
};

$seriesNoNut = $native ? function () {
    return Swisseph::positions()->at('2024-01-01 12:00:00')->series(365, 1.0)
        ->options(new CalculationOptions(noNutation: true))->getSeries();
} : null;

$best = function (callable $fn) use ($runs): array {
    $fn(); // warm-up: library load, file opens
    $times = [];
    for ($i = 0; $i < $runs; $i++) {
        $t = hrtime(true);
        $result = $fn();
        $times[] = (hrtime(true) - $t) / 1e6;
    }

    return [min($times), $result];
};

[$a, $frame] = $best($oneFrame);
[$b, $result] = $best($series);

$frames = count($result->frames);
printf("engine: %s | php %s | runs: %d\n", $native ? '1.0 native' : '0.x text path', PHP_VERSION, $runs);
printf("(a) one frame, 10 planets + Placidus : %9.3f ms  (%d bodies)\n", $a, count($frame->bodies ?? $frame->planet_bodies));
printf("(b) series(365, 1 day), default set  : %9.3f ms  (%d frames x %d bodies)\n", $b, $frames, count($result->frames[0]->bodies ?? $result->frames[0]->planet_bodies));
if ($seriesNoNut !== null) {
    [$c] = $best($seriesNoNut);
    printf("(c) same series with noNutation      : %9.3f ms  (1.0 only)\n", $c);
}
