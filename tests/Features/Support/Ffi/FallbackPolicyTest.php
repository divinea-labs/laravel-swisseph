<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Support\Ffi\FallbackPolicy;

it('reads log and throw', function (string $value) {
    config()->set('swisseph.on_ephemeris_fallback', $value);

    expect(FallbackPolicy::fromConfig())->toBe($value);
})->with(['log', 'throw']);

it('defaults to log', function () {
    config()->set('swisseph.on_ephemeris_fallback', null);

    expect(FallbackPolicy::fromConfig())->toBe('log');
});

it('rejects any other value instead of logging', function (string $value) {
    config()->set('swisseph.on_ephemeris_fallback', $value);

    FallbackPolicy::fromConfig();
})->with(['Throw', 'raise', 'ignore', ''])->throws(InvalidArgumentException::class, 'Unknown swisseph.on_ephemeris_fallback');

it('is checked with the calculation options, before any calculation', function () {
    config()->set('swisseph.on_ephemeris_fallback', 'raise');

    CalculationOptions::fromConfig();
})->throws(InvalidArgumentException::class, '"raise": expected log, throw');
