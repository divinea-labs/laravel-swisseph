<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data\Frame;

final readonly class Obliquity
{
    public function __construct(
        public float $true,
        public float $mean,
        public float $nutationLongitude,
        public float $nutationObliquity,
    ) {}

    /** @return array<string, float> */
    public function toArray(): array
    {
        return [
            'true' => $this->true,
            'mean' => $this->mean,
            'nutation_longitude' => $this->nutationLongitude,
            'nutation_obliquity' => $this->nutationObliquity,
        ];
    }
}
