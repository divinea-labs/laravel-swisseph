<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data;

use Carbon\Carbon;

/**
 * One crossing: the instant (UTC) a body reaches the longitude searched for, or, for the Moon
 * node, the instant the Moon crosses the ecliptic with its ecliptic position then.
 */
final readonly class CrossingData
{
    /**
     * @param  ?float  $longitude  the Moon's ecliptic longitude at a node crossing (degrees); null otherwise
     * @param  ?float  $latitude  the Moon's ecliptic latitude at a node crossing (degrees, within 1 mas of 0); null otherwise
     */
    public function __construct(
        public Carbon $at,
        public float $julianDayUt,
        public ?float $longitude = null,
        public ?float $latitude = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'at' => $this->at->format('Y-m-d\TH:i:s.uP'),
            'julian_day_ut' => $this->julianDayUt,
            'longitude' => $this->longitude,
            'latitude' => $this->latitude,
        ];
    }
}
