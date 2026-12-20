<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data\Frame;

final readonly class EquatorialCoordinates
{
    public function __construct(
        public float $rightAscension,
        public float $declination,
        public float $distance,
        public float $rightAscensionSpeed,
        public float $declinationSpeed,
        public float $distanceSpeed,
    ) {}

    /** Signed angular distance from the meridian (ARMC − RA), in degrees within [-180, 180). */
    public function meridianDistance(float $armc): float
    {
        return fmod(fmod($armc - $this->rightAscension + 180.0, 360.0) + 360.0, 360.0) - 180.0;
    }

    /** @return array<string, float> */
    public function toArray(): array
    {
        return [
            'right_ascension' => $this->rightAscension,
            'declination' => $this->declination,
            'distance' => $this->distance,
            'right_ascension_speed' => $this->rightAscensionSpeed,
            'declination_speed' => $this->declinationSpeed,
            'distance_speed' => $this->distanceSpeed,
        ];
    }
}
