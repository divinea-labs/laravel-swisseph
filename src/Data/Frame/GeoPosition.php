<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data\Frame;

use DivineaLabs\Swisseph\Exceptions\InvalidLocationException;

final readonly class GeoPosition
{
    public function __construct(
        public float $latitude,
        public float $longitude,
        public float $elevation = 0.0,
        public ?string $place = null,
    ) {}

    /**
     * A position checked against the library's ranges: latitude -90…90, longitude -180…180
     * (degrees, east positive), elevation -500…25000 m.
     */
    public static function validated(float $latitude, float $longitude, float $elevation = 0.0, ?string $place = null): self
    {
        if (! ($latitude >= -90.0 && $latitude <= 90.0)) {
            throw InvalidLocationException::latitude($latitude);
        }
        if (! ($longitude >= -180.0 && $longitude <= 180.0)) {
            throw InvalidLocationException::longitude($longitude);
        }
        if (! ($elevation >= -500.0 && $elevation <= 25000.0)) {
            throw InvalidLocationException::elevation($elevation);
        }

        return new self($latitude, $longitude, $elevation, $place);
    }

    /** @return array<string, float|string|null> */
    public function toArray(): array
    {
        return [
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'elevation' => $this->elevation,
            'place' => $this->place,
        ];
    }
}
