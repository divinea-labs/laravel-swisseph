<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Ffi;

use DivineaLabs\Swisseph\Exceptions\CalculationTimedOutException;

/**
 * swisseph.timeout: the native services call check() before each library search or time step,
 * so a calculation stops at most one library call after the timeout. 0 or null means no limit.
 *
 * Only calculation time counts: a service that hands results out while it runs (a generator)
 * pauses the deadline while the consumer has control and resumes it when it gets control back.
 */
final class Deadline
{
    private ?int $pausedAtNs = null;

    private function __construct(private int $atNs, private readonly float $seconds) {}

    public static function fromConfig(): ?self
    {
        $seconds = (float) config('swisseph.timeout', 10);

        return $seconds > 0 ? self::after($seconds) : null;
    }

    public static function after(float $seconds): self
    {
        return new self(hrtime(true) + (int) ($seconds * 1e9), $seconds);
    }

    /** Stops counting time, until resume(). */
    public function pause(): void
    {
        $this->pausedAtNs ??= hrtime(true);
    }

    /** Counts time again: the deadline moves by the time spent paused. */
    public function resume(): void
    {
        if ($this->pausedAtNs !== null) {
            $this->atNs += hrtime(true) - $this->pausedAtNs;
            $this->pausedAtNs = null;
        }
    }

    /** @throws CalculationTimedOutException */
    public function check(): void
    {
        if ($this->pausedAtNs === null && hrtime(true) > $this->atNs) {
            throw CalculationTimedOutException::after($this->seconds);
        }
    }
}
