<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data\Frame;

final readonly class CartesianCoordinates
{
    /**
     * @param  array{x: float, y: float, z: float, dx: float, dy: float, dz: float}|array<string, float>  $ecliptic
     * @param  array{x: float, y: float, z: float, dx: float, dy: float, dz: float}|array<string, float>  $equatorial
     */
    public function __construct(
        public array $ecliptic,
        public array $equatorial,
    ) {}

    /** @return array{ecliptic: array<string, float>, equatorial: array<string, float>} */
    public function toArray(): array
    {
        return ['ecliptic' => $this->ecliptic, 'equatorial' => $this->equatorial];
    }
}
