<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Enums;

enum EclipseType: string
{
    case TOTAL = 'total';
    case ANNULAR = 'annular';
    case PARTIAL = 'partial';
    case HYBRID = 'hybrid';
    case PENUMBRAL = 'penumbral';
}
