<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Exceptions;

class HeliacalTargetNotSetException extends \RuntimeException
{
    public static function make(): self
    {
        return new self(
            'No heliacal target set. Call forBody() or forStar() before get().'
        );
    }
}
