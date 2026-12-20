<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Exceptions;

use InvalidArgumentException;

final class LocationNotSetException extends InvalidArgumentException
{
    /** @param string $what what needs the location, e.g. "Horizontal coordinates" */
    public static function for(string $what): self
    {
        return new self("{$what} need a location: call location(\$latitude, \$longitude) first.");
    }
}
