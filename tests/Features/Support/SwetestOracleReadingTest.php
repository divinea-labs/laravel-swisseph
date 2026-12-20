<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Tests\Support\SwetestOracle;

/** Calls a private static reader of the oracle. */
function oracleRead(string $method, string $input): mixed
{
    return (new ReflectionMethod(SwetestOracle::class, $method))->invoke(null, $input);
}

it('reads value rows and skips bare labels', function () {
    expect(oracleRead('row', 'Sun, 280.1, 0.5'))->toBe(['name' => 'Sun', 'values' => [280.1, 0.5]])
        ->and(oracleRead('row', 'house  1'))->toBeNull();
});

it('fails loudly on a value cell that is not a number', function () {
    oracleRead('row', 'Sun, 280.1, oops');
})->throws(RuntimeException::class, 'Unreadable swetest cell "oops"');

it('reads a missing time as null and fails on a malformed one', function () {
    expect(oracleRead('instant', '-'))->toBeNull()
        ->and(oracleRead('instant', '19.12.2026 06:43:12.3')?->format('Y-m-d H:i'))->toBe('2026-12-19 06:43');

    oracleRead('instant', 'garbage');
})->throws(RuntimeException::class, 'Unreadable swetest time: garbage');
