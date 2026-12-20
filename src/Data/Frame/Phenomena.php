<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data\Frame;

final readonly class Phenomena
{
    public function __construct(
        public float $phaseAngle,
        public float $phase,
        public float $elongation,
        public float $apparentDiameter,
        public float $magnitude,
    ) {}

    /** @return array<string, float> */
    public function toArray(): array
    {
        return [
            'phase_angle' => $this->phaseAngle,
            'phase' => $this->phase,
            'elongation' => $this->elongation,
            'apparent_diameter' => $this->apparentDiameter,
            'magnitude' => $this->magnitude,
        ];
    }
}
