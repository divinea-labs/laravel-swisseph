<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Exceptions;

/**
 * The library used a less precise ephemeris than requested (e.g. Moshier because a .se1 file
 * is missing) and swisseph.on_ephemeris_fallback is 'throw'.
 */
class EphemerisFallbackException extends \RuntimeException
{
    public static function because(string $libraryMessage): self
    {
        return new self("Swiss Ephemeris fell back to a less precise ephemeris than requested: {$libraryMessage}");
    }
}
