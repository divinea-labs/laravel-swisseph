<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Exceptions;

use InvalidArgumentException;

/** A house cusp number the system does not have. */
final class InvalidHouseCuspException extends InvalidArgumentException
{
    public static function outOfRange(int $number, int $count): self
    {
        return new self("House cusp number must be between 1 and {$count}, {$number} given.");
    }
}
