<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data\Frame;

final readonly class Angles
{
    /** @param array<string, float>|list<float> $speeds Speeds of the angles (deg/day) as returned by the library. */
    public function __construct(
        public float $ascendant,
        public float $mc,
        public float $armc,
        public float $vertex,
        public float $equatorialAscendant,
        public float $coAscendantKoch,
        public float $coAscendantMunkasey,
        public float $polarAscendant,
        public array $speeds,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'ascendant' => $this->ascendant,
            'mc' => $this->mc,
            'armc' => $this->armc,
            'vertex' => $this->vertex,
            'equatorial_ascendant' => $this->equatorialAscendant,
            'co_ascendant_koch' => $this->coAscendantKoch,
            'co_ascendant_munkasey' => $this->coAscendantMunkasey,
            'polar_ascendant' => $this->polarAscendant,
            'speeds' => $this->speeds,
        ];
    }
}
