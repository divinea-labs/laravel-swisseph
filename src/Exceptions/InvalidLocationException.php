<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Exceptions;

use InvalidArgumentException;

/** A geographic position outside the range the Swiss Ephemeris accepts. */
final class InvalidLocationException extends InvalidArgumentException
{
    public static function latitude(float $value): self
    {
        return new self("Latitude must be between -90 and 90 degrees, {$value} given.");
    }

    public static function longitude(float $value): self
    {
        return new self("Longitude must be between -180 and 180 degrees, {$value} given.");
    }

    public static function elevation(float $value): self
    {
        return new self("Elevation must be between -500 and 25000 metres, {$value} given.");
    }
}
