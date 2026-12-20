<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Ffi;

use DivineaLabs\Swisseph\Exceptions\EphemerisFallbackException;
use Illuminate\Support\Facades\Log;

/**
 * The fallback policy (swisseph.on_ephemeris_fallback: log | throw) of the FFI pipelines,
 * applied after the synchronous compute block, never inside it.
 *
 * 'log' writes each distinct message once per process: a missing file makes every calculation
 * of a series or a worker fall back the same way. 'throw' throws every time.
 */
trait ReportsEphemerisFallback
{
    private function reportFallback(string $message): void
    {
        if (FallbackPolicy::fromConfig() === FallbackPolicy::THROW) {
            throw EphemerisFallbackException::because($message);
        }

        if (LoggedFallbacks::firstTime($message)) {
            Log::warning('laravel-swisseph: ephemeris fallback. '.$message);
        }
    }
}
