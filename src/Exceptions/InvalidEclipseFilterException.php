<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Exceptions;

use DivineaLabs\Swisseph\Enums\EclipseKind;
use InvalidArgumentException;

final class InvalidEclipseFilterException extends InvalidArgumentException
{
    public static function notAllowed(string $filter, EclipseKind $kind): self
    {
        return new self(sprintf(
            'Filter %s() is not valid for %s eclipses.',
            $filter,
            $kind->value,
        ));
    }

    public static function lunarLocalUnsupported(): self
    {
        return new self(
            'Lunar eclipses do not support local(): the package computes global lunar eclipses only; use global().',
        );
    }

    /** @param list<string> $filters */
    public static function globalNeverMatches(array $filters): self
    {
        return new self(sprintf(
            'A global solar eclipse search filtered by %s() would never match: the library keeps an eclipse only when the filters name its type and its centrality. '
            .'Use one type alone (onlyTotal(), onlyAnnular(), onlyPartial(), onlyHybrid()), or types with onlyCentral() / onlyNonCentral() - partial eclipses are non-central, hybrid ones central.',
            implode('(), ', $filters),
        ));
    }

    /** @param list<string> $filters */
    public static function localNeedsType(array $filters): self
    {
        return new self(sprintf(
            'A local solar eclipse search filtered by %s() also needs onlyTotal(), onlyPartial() or onlyAnnular(): local eclipses are only total, annular or partial, so none would ever match.',
            implode('(), ', $filters),
        ));
    }
}
