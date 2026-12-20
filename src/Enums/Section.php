<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Enums;

enum Section: string
{
    case ECLIPTIC = 'ecliptic';
    case EQUATORIAL = 'equatorial';
    case HORIZONTAL = 'horizontal';
    case CARTESIAN = 'cartesian';
    case HOUSE_POSITION = 'house_position';
    case PHENOMENA = 'phenomena';
    case NODES = 'nodes';
    case GAUQUELIN = 'gauquelin';
}
