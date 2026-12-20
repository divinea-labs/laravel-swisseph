<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Exceptions;

use RuntimeException;

/** A crossing search was started before its kind or its longitude was set. */
final class CrossingTargetNotSetException extends RuntimeException
{
    public static function kind(): self
    {
        return new self('No crossing set. Call sun(), moon(), moonNode() or heliocentric() before first() or next().');
    }

    public static function longitude(): self
    {
        return new self('No longitude set. Call longitude() before first() or next(); only moonNode() takes none.');
    }
}
