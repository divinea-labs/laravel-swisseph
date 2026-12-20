<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Library;

/*
 * Every ```php block of README.md and UPGRADE.md that contains the marker "// @test" is executed
 * against the built library, so the documented examples cannot drift from the API.
 *
 * A line `<expression>;   // <value>` of such a block whose comment starts with a recognisable
 * value (a number, an enum case, an integer, a date, a list, null) is also asserted: the
 * printed value is what the call returns. Comments that start with prose are left alone.
 */

/** @return array<string, array{0: string}> the marked blocks, keyed by file and line number */
function docsExamples(string $file): array
{
    $text = (string) file_get_contents(dirname(__DIR__, 2).'/'.$file);
    preg_match_all('/^```php\n(.*?)^```$/ms', $text, $matches, PREG_OFFSET_CAPTURE);

    $examples = [];
    foreach ($matches[1] as [$code, $offset]) {
        if (! str_contains($code, '// @test')) {
            continue;
        }
        $line = substr_count($text, "\n", 0, $offset) + 1;
        $examples["{$file} line {$line}"] = [$code];
    }

    return $examples;
}

/**
 * The documented value of a comment as a PHP expression, or null when the comment is prose. A value
 * written "268.5648…" is cut or rounded at its last digit, so it matches within one unit of that digit.
 */
function docsValueOf(string $comment): ?string
{
    $comment = trim($comment);

    return match (true) {
        (bool) preg_match('/^(-?\d+\.\d+)…/', $comment, $m) => 'abs($value - '.$m[1].') < '.sprintf('%.'.strlen(explode('.', $m[1])[1]).'F', 10 ** -strlen(explode('.', $m[1])[1])),
        (bool) preg_match('/^(\d{4}-\d\d-\d\d)(?: (\d\d:\d\d(?::\d\d)?) UTC)?(?:\s|$)/', $comment, $m) => isset($m[2])
            ? "\$value->utc()->format('Y-m-d H:i".(strlen($m[2]) > 5 ? ':s' : '')."') === '{$m[1]} {$m[2]}'"
            : "\$value->format('Y-m-d') === '{$m[1]}'",
        (bool) preg_match('/^(\w+::[A-Z_]+)(?:\s|$)/', $comment, $m) => "\$value === \\DivineaLabs\\Swisseph\\Enums\\{$m[1]}",
        (bool) preg_match('/^(\d+)$/', $comment, $m) => "\$value === {$m[1]}",
        (bool) preg_match('/^(\[.*\])$/', $comment, $m) => "\$value === {$m[1]}",
        (bool) preg_match('/^null(?:[:\s]|$)/', $comment) => '$value === null',
        default => null,
    };
}

/** The block with a check after every line whose comment documents a value. */
function docsWithAssertions(string $code): string
{
    $out = [];
    foreach (explode("\n", $code) as $line) {
        $out[] = $line;
        if (preg_match('/^(?:(\$\w+) = )?(.+?);\s+\/\/ (.+)$/', $line, $m) !== 1) {
            continue;
        }
        [, $variable, $expression, $comment] = $m;
        if (str_starts_with($expression, 'use ') || ($variable === '' && ! preg_match('/^(\$|count\(|array_keys\()/', $expression))) {
            continue;
        }
        $check = docsValueOf($comment);
        if ($check === null) {
            continue;
        }
        $value = $variable !== '' ? $variable : $expression;
        $quoted = var_export($comment, true);
        $out[] = "\$value = {$value}; if (! ({$check})) { throw new RuntimeException('documented as '.{$quoted}.' but got '.json_encode(\$value instanceof \\UnitEnum ? \$value->name : (\$value instanceof \\DateTimeInterface ? \$value->format('c') : \$value))); }";
    }

    return implode("\n", $out);
}

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

it('marks the README and UPGRADE examples to run', function () {
    expect(count(docsExamples('README.md')))->toBeGreaterThanOrEqual(10)
        ->and(count(docsExamples('UPGRADE.md')))->toBeGreaterThanOrEqual(1);
});

it('finds a documented value to check in the README examples', function () {
    // guards the regexes of docsValueOf (the checks themselves run in "runs the example"): the number of checked lines is the number of documented values: not zero, and not lost by a regex change
    $checks = 0;
    foreach (docsExamples('README.md') as [$code]) {
        $checks += substr_count(docsWithAssertions($code), 'documented as');
    }

    expect($checks)->toBeGreaterThanOrEqual(8);
});

it('runs the example', function (string $code) {
    $result = eval(docsWithAssertions($code));

    expect($result)->toBeNull();
})->with(docsExamples('README.md') + docsExamples('UPGRADE.md'));

it('restores the 0.x results with the options UPGRADE shows, as the config does', function () {
    $options = Swisseph::positions()->at('2026-03-20 12:00')
        ->options(new CalculationOptions(truePositions: true, noNutation: true))->get();
    config()->set('swisseph.calculation.true_positions', true);
    config()->set('swisseph.calculation.no_nutation', true);
    $configured = Swisseph::positions()->at('2026-03-20 12:00')->get();
    config()->set('swisseph.calculation.true_positions', false);
    config()->set('swisseph.calculation.no_nutation', false);
    $apparent = Swisseph::positions()->at('2026-03-20 12:00')->get();

    $sun = fn ($frame) => $frame->body(PlanetBody::SUN)->ecliptic->longitude;
    expect($sun($options))->toBe($sun($configured))
        ->and($sun($apparent))->not->toBe($sun($options))
        ->and(abs($sun($apparent) - $sun($options)))->toBeLessThan(0.01); // "up to about 20″" (0.0056°)
});

it('uses no 0.x builder name the 1.0 API renamed', function (string $removed) {
    $readme = (string) file_get_contents(dirname(__DIR__, 2).'/README.md');

    expect($readme)->not->toContain($removed);
})->with(['setDateTime(', 'setDiscMode(', 'setRiseBody(', 'getRiseSetEvents', 'getSunEvents(', 'withAtmosphere(']);
