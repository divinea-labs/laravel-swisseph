<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data\Frame;

use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Exceptions\InvalidHouseCuspException;

final readonly class HouseCusps
{
    /**
     * @param  array<int, float>  $cusps  1-based cusp longitudes
     * @param  array<int, float>  $cuspSpeeds
     */
    public function __construct(
        public HouseSystems $requested,
        public HouseSystems $used,
        public array $cusps,
        public array $cuspSpeeds,
        public Angles $angles,
    ) {}

    /** True when the library used another system than requested (e.g. Placidus at polar latitudes). */
    public function fellBack(): bool
    {
        return $this->requested !== $this->used;
    }

    /** @throws InvalidHouseCuspException when the system has no cusp $n (12 cusps; the Gauquelin system has 36) */
    public function cusp(int $n): float
    {
        if (! array_key_exists($n, $this->cusps)) {
            throw InvalidHouseCuspException::outOfRange($n, count($this->cusps));
        }

        return $this->cusps[$n];
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'requested' => $this->requested->value,
            'used' => $this->used->value,
            'cusps' => $this->cusps,
            'cusp_speeds' => $this->cuspSpeeds,
            'angles' => $this->angles->toArray(),
        ];
    }
}
