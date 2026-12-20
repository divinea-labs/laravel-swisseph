<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Exceptions;

use DivineaLabs\Swisseph\Enums\PlanetBody;
use InvalidArgumentException;

/**
 * The body cannot be used for this calculation: the library cannot compute the event or the
 * values for it.
 */
final class UnsupportedEventBodyException extends InvalidArgumentException
{
    public static function for(PlanetBody $body, string $event, string $reason): self
    {
        return new self(sprintf('%s (%s) cannot be used for %s: %s.', $body->getName(), $body->name, $event, $reason));
    }
}
