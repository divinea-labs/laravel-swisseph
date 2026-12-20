<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data\Frame;

/**
 * One body in a frame. A section that was not requested is null; so are $nodes for a body the
 * library has no nodes and apsides of (lunar nodes and apsides, fictitious bodies, planetary
 * moons, fixed stars) and $gauquelinSector when a rise/set method finds no rise or set (a
 * circumpolar body).
 */
final readonly class BodyPosition
{
    public function __construct(
        public BodyRef $body,
        public EclipticCoordinates $ecliptic,
        public ?EquatorialCoordinates $equatorial = null,
        public ?HorizontalCoordinates $horizontal = null,
        public ?CartesianCoordinates $cartesian = null,
        public ?float $housePosition = null,
        public ?Phenomena $phenomena = null,
        public ?NodesApsides $nodes = null,
        public ?float $gauquelinSector = null,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'body' => $this->body->toArray(),
            'ecliptic' => $this->ecliptic->toArray(),
            'equatorial' => $this->equatorial?->toArray(),
            'horizontal' => $this->horizontal?->toArray(),
            'cartesian' => $this->cartesian?->toArray(),
            'house_position' => $this->housePosition,
            'phenomena' => $this->phenomena?->toArray(),
            'nodes' => $this->nodes?->toArray(),
            'gauquelin_sector' => $this->gauquelinSector,
        ];
    }
}
