<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data;

use DivineaLabs\Swisseph\Enums\HouseSystems;

/** The house an ecliptic point falls in, as a number: 1.0 ≤ value < 13.0 (< 37.0 for Gauquelin sectors). */
final readonly class HousePosition
{
    public function __construct(
        public float $value,
        public HouseSystems $requested,
        public HouseSystems $used,
    ) {}

    /** True when the library could not compute the requested system and used another (Porphyry). */
    public function fellBack(): bool
    {
        return $this->requested !== $this->used;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'requested' => $this->requested->value,
            'used' => $this->used->value,
        ];
    }
}
