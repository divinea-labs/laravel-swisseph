<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data\Frame;

final readonly class NodesApsides
{
    public function __construct(
        public EclipticCoordinates $ascending,
        public EclipticCoordinates $descending,
        public EclipticCoordinates $perihelion,
        public EclipticCoordinates $aphelion,
    ) {}

    /** @return array<string, array<string, float>> */
    public function toArray(): array
    {
        return [
            'ascending' => $this->ascending->toArray(),
            'descending' => $this->descending->toArray(),
            'perihelion' => $this->perihelion->toArray(),
            'aphelion' => $this->aphelion->toArray(),
        ];
    }
}
