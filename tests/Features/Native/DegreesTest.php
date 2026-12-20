<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Native\Degrees;

it('normalises degrees to [0, 360) like swe_degnorm', function (float $in, float $out) {
    expect(Degrees::normalized($in))->toBe($out);
})->with([
    'inside' => [123.5, 123.5],
    'full turn' => [360.0, 0.0],
    'negative' => [-90.0, 270.0],
    'several turns' => [725.0, 5.0],
    'just below zero' => [-1e-14, 0.0],
    'tiny negative that would round to 360' => [-1e-17, 0.0],
]);

it('gives the signed arc a − b in [-180, 180) like swe_difdeg2n', function (float $a, float $b, float $arc) {
    expect(Degrees::signedArc($a, $b))->toBe($arc);
})->with([
    'ahead' => [10.0, 350.0, 20.0],
    'behind' => [350.0, 10.0, -20.0],
    'opposite' => [180.0, 0.0, -180.0],
]);
