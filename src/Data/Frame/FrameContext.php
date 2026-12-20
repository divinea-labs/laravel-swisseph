<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data\Frame;

use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Sidereal;

final readonly class FrameContext
{
    /** @param EphemerisKind $ephemeris The ephemeris the library actually used. */
    public function __construct(
        public ObserverPosition $observer,
        public ?PlanetBody $center,
        public ?Sidereal $sidereal,
        public ?float $ayanamsha,
        public int $flags,
        public EphemerisKind $ephemeris,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'observer' => $this->observer->value,
            'center' => $this->center?->name,
            'sidereal' => $this->sidereal?->name,
            'ayanamsha' => $this->ayanamsha,
            'flags' => $this->flags,
            'ephemeris' => $this->ephemeris->value,
        ];
    }
}
