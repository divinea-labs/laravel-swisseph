<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Enums;

enum EphemerisKind: string
{
    case SWISS = 'swiss';
    case JPL = 'jpl';
    case MOSHIER = 'moshier';
}
