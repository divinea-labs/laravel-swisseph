<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Crossings;

/**
 * What a CrossingsBuilder searches; the value is the builder method that selects it.
 *
 * @internal
 */
enum CrossingKind: string
{
    case SUN = 'sun';
    case MOON = 'moon';
    case MOON_NODE = 'moonNode';
    case HELIOCENTRIC = 'heliocentric';
}
