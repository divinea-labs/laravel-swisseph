<?php

use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Heliacal\HeliacalBuilder;
use DivineaLabs\Swisseph\Support\OrbitalElements\OrbitalElementsBuilder;
use DivineaLabs\Swisseph\Support\Positions\PositionsBuilder;
use DivineaLabs\Swisseph\Support\Rising\RisingsBuilder;

it('exposes fresh sub-builders per pipeline', function () {
    expect(Swisseph::positions())->toBeInstanceOf(PositionsBuilder::class)
        ->and(Swisseph::risings())->toBeInstanceOf(RisingsBuilder::class)
        ->and(Swisseph::heliacal())->toBeInstanceOf(HeliacalBuilder::class)
        ->and(Swisseph::heliacal())->not->toBe(Swisseph::heliacal())
        ->and(Swisseph::orbitalElements())->toBeInstanceOf(OrbitalElementsBuilder::class);
});

it('shares one library handle per container', function () {
    expect(app(Library::class))->toBe(app(Library::class));
});
