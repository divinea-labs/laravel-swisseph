<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Enums;

/**
 * How positions relate to a reference body (swetest -d / -D): the difference body − reference,
 * or the midpoint of the two.
 */
enum Relation: string
{
    case DIFFERENCE = 'difference';
    case MIDPOINT = 'midpoint';
}
