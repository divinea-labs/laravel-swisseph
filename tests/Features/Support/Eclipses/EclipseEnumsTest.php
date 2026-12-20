<?php

use DivineaLabs\Swisseph\Enums\EclipseKind;
use DivineaLabs\Swisseph\Enums\EclipseScope;

it('exposes solar and lunar kinds', function () {
    expect(EclipseKind::SOLAR->value)->toBe('solar');
    expect(EclipseKind::LUNAR->value)->toBe('lunar');
});

it('exposes global and local scopes', function () {
    expect(EclipseScope::GLOBAL->value)->toBe('global');
    expect(EclipseScope::LOCAL->value)->toBe('local');
});
