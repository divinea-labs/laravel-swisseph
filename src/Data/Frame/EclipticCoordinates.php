<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data\Frame;

use DivineaLabs\Swisseph\Enums\ZodiacSign;

final readonly class EclipticCoordinates
{
    private const AU_KM = 149597870.7;

    private const AU_PER_LIGHT_YEAR = 63241.0770843;

    public function __construct(
        public float $longitude,
        public float $latitude,
        public float $distance,
        public float $longitudeSpeed,
        public float $latitudeSpeed,
        public float $distanceSpeed,
    ) {}

    public function sign(): ZodiacSign
    {
        return ZodiacSign::fromLongitude($this->longitude);
    }

    public function degreeInSign(): float
    {
        $normalized = fmod(fmod($this->longitude, 360.0) + 360.0, 360.0);

        return fmod($normalized, 30.0);
    }

    public function isRetrograde(): bool
    {
        return $this->longitudeSpeed < 0.0;
    }

    /** Distance in kilometres (distance is in AU). */
    public function distanceKm(): float
    {
        return $this->distance * self::AU_KM;
    }

    /** Distance in light years (distance is in AU). */
    public function distanceLightYears(): float
    {
        return $this->distance / self::AU_PER_LIGHT_YEAR;
    }

    /** @return array<string, float> */
    public function toArray(): array
    {
        return [
            'longitude' => $this->longitude,
            'latitude' => $this->latitude,
            'distance' => $this->distance,
            'longitude_speed' => $this->longitudeSpeed,
            'latitude_speed' => $this->latitudeSpeed,
            'distance_speed' => $this->distanceSpeed,
        ];
    }
}
