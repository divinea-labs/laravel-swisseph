<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data\Frame;

final readonly class HorizontalCoordinates
{
    public function __construct(
        public float $azimuth,
        public float $trueAltitude,
        public float $apparentAltitude,
    ) {}

    public function zenithDistance(): float
    {
        return 90.0 - $this->trueAltitude;
    }

    public function isAboveHorizon(): bool
    {
        return $this->apparentAltitude > 0.0;
    }

    /** @return array<string, float> */
    public function toArray(): array
    {
        return [
            'azimuth' => $this->azimuth,
            'true_altitude' => $this->trueAltitude,
            'apparent_altitude' => $this->apparentAltitude,
        ];
    }
}
