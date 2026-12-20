<?php

/*
 * One target per arch() rule: expect([...]) over several targets passes even when one of them
 * breaks the rule (Pest), so every list below is expanded into one rule per entry. Pest's
 * ignoring() drops matching dependencies as well as targets, and its arch rules see neither
 * global functions that are not defined (ray() without spatie/ray) nor internal classes (FFI):
 * those rules read the tokens of src/ instead.
 */

/**
 * The tokens of every PHP file under src/, by file name relative to src/.
 *
 * @return array<string, list<array{0: int, 1: string, 2: int}|string>>
 */
function archSourceTokens(): array
{
    $tokens = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__.'/../src', FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        if ($file->getExtension() === 'php') {
            $tokens[substr($file->getPathname(), strlen(__DIR__.'/../src/'))] = token_get_all((string) file_get_contents($file->getPathname()));
        }
    }
    ksort($tokens);

    return $tokens;
}

/** The token at $i of a token_get_all() list, skipping whitespace and comments in $step direction. */
function archSignificantToken(array $tokens, int $i, int $step): array|string|null
{
    for ($i += $step; isset($tokens[$i]); $i += $step) {
        if (! is_array($tokens[$i]) || ! in_array($tokens[$i][0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true)) {
            return $tokens[$i];
        }
    }

    return null;
}

/** Every namespace and class directly under DivineaLabs\Swisseph (a directory or file in src/). */
function archPackageTargets(): array
{
    return array_map(
        static fn (string $path): string => 'DivineaLabs\Swisseph\\'.basename($path, '.php'),
        glob(__DIR__.'/../src/*') ?: [],
    );
}

it('never calls a debugging function', function (string $function) {
    $offenders = [];
    foreach (archSourceTokens() as $file => $tokens) {
        foreach ($tokens as $i => $token) {
            if (! is_array($token) || ! in_array($token[0], [T_STRING, T_NAME_FULLY_QUALIFIED], true) || ltrim($token[1], '\\') !== $function) {
                continue;
            }
            $before = archSignificantToken($tokens, $i, -1);
            $isMember = is_array($before) && in_array($before[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION], true);
            if (! $isMember && archSignificantToken($tokens, $i, 1) === '(') {
                $offenders[] = "{$file}:{$token[2]}";
            }
        }
    }

    expect($offenders)->toBe([]);
})->with(['dd', 'dump', 'ray', 'var_dump']);

it('never uses the backtick shell-execution operator in the source', function () {
    // Found in PlanetBody descriptions: prose in backticks is a shell command in PHP, not a string.
    $offenders = [];
    foreach (archSourceTokens() as $file => $tokens) {
        if (in_array('`', $tokens, true)) {
            $offenders[] = $file;
        }
    }

    expect($offenders)->toBe([]);
});

/** The only src/ files that may touch FFI; native/preload.php must preload each of them. */
const ARCH_FFI_FILES = ['Native/SwissEph.php', 'Native/Loader.php'];

it('touches FFI only in the binding and its loader', function () {
    $offenders = [];
    foreach (archSourceTokens() as $file => $tokens) {
        if (in_array($file, ARCH_FFI_FILES, true)) {
            continue;
        }
        foreach ($tokens as $token) {
            if (is_array($token) && in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true)
                && preg_match('/^\\\\?FFI(\\\\|$)/', $token[1]) === 1) {
                $offenders[] = "{$file}:{$token[2]}";
            }
        }
    }

    expect($offenders)->toBe([]);
});

// Under ffi.enable=preload a non-CLI SAPI allows the FFI API (FFI::scope(), $ffi->new(),
// FFI::string(), …) only from preloaded code: every class that touches FFI is preloaded.
it('preloads every file that touches FFI', function () {
    $preload = (string) file_get_contents(dirname(__DIR__).'/native/preload.php');

    foreach (ARCH_FFI_FILES as $file) {
        // require/include (_once), with or without parentheses, either quote style.
        $pattern = '~\b(?:require|include)(?:_once)?\s*\(?\s*__DIR__\s*\.\s*([\'"])/\.\./src/'.preg_quote($file, '~').'\1~';
        expect(preg_match($pattern, $preload))->toBe(1, "native/preload.php does not require src/{$file}");
    }
});

// The name check above misses a handle passed around untyped: FFI's instance methods
// ($ffi->new(), ->cast(), ->type(), …) may be called only in the preloaded files too.
it('calls FFI handle methods only in the binding and its loader', function () {
    // Generic names on purpose (new, cast, type, free): a future non-FFI method of that name outside the
    // binding is a false positive; rename it, or add an exception here with the reason.
    $methods = ['new', 'cast', 'type', 'arrayType', 'addr', 'sizeof', 'alignof', 'typeof', 'memcpy', 'memcmp', 'memset', 'isNull', 'free'];
    $offenders = [];
    foreach (archSourceTokens() as $file => $tokens) {
        if (in_array($file, ARCH_FFI_FILES, true)) {
            continue;
        }
        foreach ($tokens as $i => $token) {
            if (is_array($token) && $token[0] === T_STRING && in_array($token[1], $methods, true)
                && is_array($before = archSignificantToken($tokens, $i, -1))
                && in_array($before[0], [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR], true)
                && archSignificantToken($tokens, $i, 1) === '(') {
                $offenders[] = "{$file}:{$token[2]} ->{$token[1]}()";
            }
        }
    }

    expect($offenders)->toBe([]);
});

// The binding only: the native services above it (Native\Library, Native\Positions\…,
// CalculationOptions) are Laravel code (config, Carbon, logging), as the 1.0 layering puts them
// in this namespace.
foreach ([
    'DivineaLabs\Swisseph\Native\SwissEph',
    'DivineaLabs\Swisseph\Native\Loader',
    'DivineaLabs\Swisseph\Native\Constants',
    'DivineaLabs\Swisseph\Native\SwissEphException',
    'DivineaLabs\Swisseph\Native\FfiUnavailableException',
] as $class) {
    arch("{$class} does not depend on Laravel, Spatie or Carbon")
        ->expect($class)
        ->not->toUse(['Illuminate', 'Spatie', 'Carbon']);
}

// 1.0 computes in-process on the library: the swetest CLI is a test oracle only. One rule per
// namespace of src/ (DivineaLabs\Swisseph itself would include the tests' classes).
foreach (archPackageTargets() as $target) {
    arch("{$target} never spawns a process")
        ->expect($target)
        ->not->toUse('Symfony\Component\Process');

    arch("{$target} never uses test code")
        ->expect($target)
        ->not->toUse('DivineaLabs\Swisseph\Tests');
}
