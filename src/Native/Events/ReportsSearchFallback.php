<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native\Events;

use DivineaLabs\Swisseph\Support\Ffi\ReportsEphemerisFallback;

/**
 * Reports the fallback an EclipseCalls search met, once, after the search (the policy of
 * ReportsEphemerisFallback).
 *
 * @internal
 */
trait ReportsSearchFallback
{
    use ReportsEphemerisFallback;

    private function reportAfter(EclipseCalls $calls): void
    {
        $fallback = $calls->fallback();
        if ($fallback !== null) {
            $this->reportFallback($fallback);
        }
    }
}
