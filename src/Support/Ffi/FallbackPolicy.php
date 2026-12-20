<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Ffi;

use InvalidArgumentException;

/**
 * swisseph.on_ephemeris_fallback: 'log' (the default) or 'throw'. Any other value throws, so a
 * typo cannot silently turn a requested 'throw' into logging.
 *
 * @internal
 */
final class FallbackPolicy
{
    public const LOG = 'log';

    public const THROW = 'throw';

    /** @return self::LOG|self::THROW */
    public static function fromConfig(): string
    {
        $policy = config('swisseph.on_ephemeris_fallback') ?? self::LOG;

        return match ($policy) {
            self::LOG => self::LOG,
            self::THROW => self::THROW,
            default => throw new InvalidArgumentException(sprintf(
                'Unknown swisseph.on_ephemeris_fallback "%s": expected %s, %s.',
                is_scalar($policy) ? (string) $policy : get_debug_type($policy),
                self::LOG,
                self::THROW,
            )),
        };
    }
}
