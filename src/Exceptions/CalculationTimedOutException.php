<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Exceptions;

use RuntimeException;
use Throwable;

/**
 * A calculation ran longer than swisseph.timeout seconds. Thrown between two library calls (one
 * library call itself cannot be interrupted, so a calculation can overrun by the length of one).
 */
class CalculationTimedOutException extends RuntimeException
{
    public static function after(float $seconds, ?Throwable $previous = null): self
    {
        return new self("The calculation exceeded swisseph.timeout ({$seconds} s).", 0, $previous);
    }
}
