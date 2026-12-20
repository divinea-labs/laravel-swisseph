<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data;

use Spatie\LaravelData\Data;

/**
 * The sub-point (latitude, longitude; decimal degrees) of a global occultation.
 */
class OccultationLocation extends Data
{
    public function __construct(
        public readonly float $latitude,
        public readonly float $longitude,
    ) {}
}
