<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Native\FfiUnavailableException;
use Symfony\Component\Process\Process;

it('loads the library through opcache.preload and FFI::scope', function () {
    requireNativeLibrary();
    $root = dirname(__DIR__, 2);

    $process = new Process([
        PHP_BINARY,
        '-d', 'opcache.enable_cli=1',
        '-d', 'opcache.preload='.$root.'/native/preload.php',
        '-d', 'ffi.enable=preload',
        '-r', 'require "'.$root.'/vendor/autoload.php"; use DivineaLabs\Swisseph\Native\{Loader, SwissEph}; echo (new SwissEph(Loader::load(null)))->version();',
    ], env: ['SWISSEPH_LIBRARY' => nativeLibraryPath()]);
    $process->run();

    expect($process->getErrorOutput())->toBe('')
        ->and($process->getOutput())->toBe('2.10.04');
});

/**
 * GET / of tests/Native/fixtures/sun-router.php served by `php -S` with the given ini settings:
 * the cli-server SAPI restricts the FFI API like PHP-FPM, which the CLI does not. The router loads
 * the test library as the configured one (swisseph.library); $preloadLibrary is SWISSEPH_LIBRARY
 * as native/preload.php sees it (false: unset).
 *
 * @param  list<string>  $ini
 * @return array<string, mixed>
 */
function sunOverCliServer(array $ini, string|false|null $preloadLibrary = null): array
{
    if (! extension_loaded('Zend OPcache')) {
        test()->markTestSkipped('opcache is not available');
    }
    $root = dirname(__DIR__, 2);

    // A free port can be taken between closing the probe socket and php -S binding it: retry then.
    for ($attempt = 1; ; $attempt++) {
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        $address = stream_socket_get_name($socket, false);
        fclose($socket);

        $server = new Process(
            [PHP_BINARY, ...array_merge(...array_map(fn (string $setting): array => ['-d', $setting], $ini)), '-S', $address, $root.'/tests/Native/fixtures/sun-router.php'],
            env: [
                'SWISSEPH_LIBRARY' => $preloadLibrary ?? nativeLibraryPath(),
                'SWISSEPH_TEST_LIBRARY' => nativeLibraryPath(),
                'SWISSEPH_TEST_EPHE' => nativeEpheDir(),
            ],
        );
        $server->start();

        $deadline = microtime(true) + 10;
        while (! str_contains($server->getErrorOutput().$server->getOutput(), 'started')) { // php -S logs "Development Server (...) started"
            if (! $server->isRunning() || microtime(true) > $deadline) {
                $server->stop(0);
                if ($attempt < 3 && str_contains($server->getErrorOutput().$server->getOutput(), 'Address already in use')) {
                    continue 2;
                }
                throw new RuntimeException('php -S did not start: '.$server->getErrorOutput().$server->getOutput());
            }
            usleep(20_000);
        }
        break;
    }

    try {
        // A wedged server fails the test after 10 s instead of default_socket_timeout (60 s).
        $body = file_get_contents('http://'.$address.'/', context: stream_context_create(['http' => ['ignore_errors' => true, 'timeout' => 10]]));

        expect($body)->toBeString();

        return json_decode((string) $body, true, flags: JSON_THROW_ON_ERROR) + ['server_log' => $server->getErrorOutput()];
    } finally {
        $server->stop(0);
    }
}

/** @return list<string> ini settings that preload native/preload.php */
function preloadIni(): array
{
    $ini = [
        'ffi.enable=preload',
        'opcache.enable=1',
        'opcache.enable_cli=1',
        'opcache.preload='.dirname(__DIR__, 2).'/native/preload.php',
    ];
    // Required as root (a CI container); any other user makes opcache warn that it is ignored.
    if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
        $ini[] = 'opcache.preload_user=root';
    }

    return $ini;
}

it('computes over a restricted SAPI with ffi.enable=preload and opcache.preload', function () {
    requireNativeLibrary();

    $response = sunOverCliServer(preloadIni());

    expect($response['error'] ?? null)->toBeNull($response['message'] ?? '')
        ->and($response['preloaded'])->toBeTrue()
        ->and($response['longitude'])->toEqualWithDelta(280.3689185203509, 1e-9)
        ->and($response['warning'])->toBeNull()
        ->and($response['server_log'])->not->toContain('Warning'); // "Can't preload unlinked class …"
});

// The preloaded Loader may FFI::cdef() the configured library, so SWISSEPH_LIBRARY need not reach
// the PHP master; native/preload.php then preloads the default path only when it exists.
it('computes from the configured library when SWISSEPH_LIBRARY is unset at preload time', function () {
    requireNativeLibrary();

    $response = sunOverCliServer(preloadIni(), preloadLibrary: false);

    expect($response['error'] ?? null)->toBeNull($response['message'] ?? '')
        ->and($response['preloaded'])->toBe(is_file('/usr/local/lib/libswe.so'))
        ->and($response['longitude'])->toEqualWithDelta(280.3689185203509, 1e-9)
        ->and($response['server_log'])->not->toContain('Warning');
});

it('computes over a restricted SAPI with ffi.enable=1 and no preload', function () {
    requireNativeLibrary();

    $response = sunOverCliServer(['ffi.enable=1', 'opcache.enable=1', 'opcache.enable_cli=1', 'opcache.preload=']);

    expect($response['error'] ?? null)->toBeNull($response['message'] ?? '')
        ->and($response['preloaded'])->toBeFalse()
        ->and($response['longitude'])->toEqualWithDelta(280.3689185203509, 1e-9)
        ->and($response['warning'])->toBeNull();
});

it('explains the missing preload over a restricted SAPI with ffi.enable=preload and no opcache.preload', function () {
    requireNativeLibrary();

    $response = sunOverCliServer(['ffi.enable=preload', 'opcache.enable=1', 'opcache.enable_cli=1', 'opcache.preload=']);

    expect($response['error'])->toBe(FfiUnavailableException::class)
        ->and($response['message'])->toContain('ffi.enable', 'opcache.preload', 'native/preload.php');
});

/**
 * Runs $code in a CLI subprocess with the package's autoloader and the given ini settings.
 *
 * @param  list<string>  $ini
 */
function loaderInCli(string $code, array $ini = []): Process
{
    $process = new Process([
        PHP_BINARY,
        ...array_merge(...array_map(fn (string $setting): array => ['-d', $setting], $ini)),
        '-r', 'require "'.dirname(__DIR__, 2).'/vendor/autoload.php"; use DivineaLabs\Swisseph\Native\Loader; '.$code,
    ]);
    $process->run();

    return $process;
}

it('reports whether Loader::preload() loaded the library', function () {
    requireNativeLibrary();

    $process = loaderInCli('var_export(Loader::preload('.var_export(nativeLibraryPath(), true).'));');

    expect($process->getErrorOutput())->toBe('')
        ->and($process->getOutput())->toBe('true');
});

// A preload script must never stop PHP from starting: an FFI::load() that throws becomes a warning.
it('warns instead of throwing when FFI::load() refuses the library', function () {
    $process = loaderInCli('var_export(Loader::preload("/nonexistent/libswe.so")); echo " survived";', ['display_errors=stderr']);

    expect($process->getExitCode())->toBe(0)
        ->and($process->getOutput())->toBe('false survived')
        ->and($process->getErrorOutput())->toContain('Warning', 'cannot preload /nonexistent/libswe.so');
});

// Only PHP's own refusal in the opcache.preload_user child (tests/fpm/run.sh scenario a runs the real
// one, and checks its log has no "cannot preload") is silent: any other refusal still warns.
it('warns about any other refusal even under opcache.preload_user', function () {
    if (! extension_loaded('Zend OPcache')) {
        test()->markTestSkipped('opcache is not available');
    }

    $process = loaderInCli('var_export(Loader::preload("/nonexistent/libswe.so"));', ['display_errors=stderr', 'opcache.preload_user=nobody']);

    expect($process->getExitCode())->toBe(0)
        ->and($process->getOutput())->toBe('false')
        ->and($process->getErrorOutput())->toContain('Warning', 'cannot preload /nonexistent/libswe.so');
});

it('leaves no temporary file behind', function () {
    requireNativeLibrary();
    $tmp = sys_get_temp_dir().'/swisseph-preload-'.getmypid().'-'.bin2hex(random_bytes(4));
    mkdir($tmp);

    try {
        $process = loaderInCli('var_export(Loader::preload('.var_export(nativeLibraryPath(), true).'));', ['sys_temp_dir='.$tmp]);

        expect($process->getOutput())->toBe('true')
            ->and(array_values(array_diff((array) scandir($tmp), ['.', '..'])))->toBe([]);
    } finally {
        array_map('unlink', (array) glob($tmp.'/*'));
        rmdir($tmp);
    }
});

/**
 * PHP with opcache but without ext-ffi (php -n loads no shared extension; Debian enables ext-ffi per
 * SAPI, so PHP-FPM can lack it while the CLI has it).
 *
 * @param  list<string>  $args
 */
function phpWithoutFfi(array $args, array $env = []): Process
{
    $probe = new Process([PHP_BINARY, '-n', '-d', 'zend_extension=opcache', '-r', 'echo extension_loaded("ffi") ? "ffi" : "", extension_loaded("Zend OPcache") ? "" : " no-opcache";']);
    $probe->run();
    $missing = trim($probe->getOutput());
    if ($missing !== '') {
        // ext-ffi compiled into the binary, or no shared opcache: this PHP cannot run the case
        test()->markTestSkipped("php -n must load opcache and not ext-ffi for this test (got: {$missing})");
    }

    $process = new Process([PHP_BINARY, '-n', '-d', 'zend_extension=opcache', '-d', 'display_errors=stderr', ...$args], env: $env);
    $process->run();

    return $process;
}

it('returns false with a warning when ext-ffi is not loaded', function () {
    requireNativeLibrary();
    $src = dirname(__DIR__, 2).'/src/Native';

    // the classes directly: Composer's platform check would stop at the missing ext-ffi
    $process = phpWithoutFfi(['-r', 'require "'.$src.'/FfiUnavailableException.php"; require "'.$src.'/Loader.php"; var_export(DivineaLabs\Swisseph\Native\Loader::preload('.var_export(nativeLibraryPath(), true).'));']);

    expect($process->getExitCode())->toBe(0)
        ->and($process->getOutput())->toBe('false')
        ->and($process->getErrorOutput())->toContain('Warning', 'cannot preload', 'ext-ffi');
});

// The reviewer's reproduction: a library found at preload time, opcache without ext-ffi.
it('never stops PHP from starting when opcache preloads native/preload.php without ext-ffi', function () {
    requireNativeLibrary();

    $process = phpWithoutFfi(
        ['-d', 'opcache.enable_cli=1', '-d', 'opcache.preload='.dirname(__DIR__, 2).'/native/preload.php', '-r', 'echo "alive";'],
        ['SWISSEPH_LIBRARY' => nativeLibraryPath()],
    );

    expect($process->getExitCode())->toBe(0)
        ->and($process->getOutput())->toBe('alive')
        ->and($process->getErrorOutput())->toContain('cannot preload')->not->toContain('Fatal');
});

it('names opcache.preload_user when nothing is preloaded and no library is configured', function (array $ini, bool $named) {
    if (! extension_loaded('Zend OPcache')) {
        test()->markTestSkipped('opcache is not available');
    }

    $process = loaderInCli('try { Loader::load(null); } catch (Throwable $e) { echo $e->getMessage(); }', $ini);

    expect($process->getOutput())->toContain('no library path is configured (swisseph.library)');
    if ($named) {
        expect($process->getOutput())->toContain('opcache.preload_user', 'ffi.preload', 'SWISSEPH_LIBRARY in .env');
    } else {
        expect($process->getOutput())->not->toContain('opcache.preload_user');
    }
})->with([
    'with opcache.preload_user' => [['opcache.preload_user=nobody'], true],
    'without' => [['opcache.preload_user='], false],
]);
