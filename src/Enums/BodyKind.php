<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Enums;

enum BodyKind: string
{
    case PLANET = 'planet';
    case FIXED_STAR = 'fixed_star';
    case ASTEROID = 'asteroid';
    case MOON = 'moon';
    case FICTITIOUS = 'fictitious';
}
