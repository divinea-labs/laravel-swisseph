<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Exceptions;

use InvalidArgumentException;

final class InvalidPlanetBodySelectionException extends InvalidArgumentException
{
    public static function emptyStarName(): self
    {
        return new self('A fixed star needs a catalog name.');
    }

    /** @param string $kind "asteroid" or "planetary moon" */
    public static function nonPositiveNumber(string $kind, int $number): self
    {
        return new self(sprintf('%s number must be positive, got %d.', ucfirst($kind), $number));
    }
}
