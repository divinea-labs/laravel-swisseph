<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Ffi;

/**
 * Fallback messages already logged by this process (a worker, or one request under PHP-FPM).
 * Bounded: the messages name ephemeris files, so there are few distinct ones.
 *
 * @internal
 */
final class LoggedFallbacks
{
    private const LIMIT = 256;

    /** @var array<string, true> */
    private static array $messages = [];

    public static function firstTime(string $message): bool
    {
        if (isset(self::$messages[$message])) {
            return false;
        }
        if (count(self::$messages) >= self::LIMIT) {
            self::$messages = [];
        }
        self::$messages[$message] = true;

        return true;
    }

    /** For tests: every message logs again. */
    public static function flush(): void
    {
        self::$messages = [];
    }
}
