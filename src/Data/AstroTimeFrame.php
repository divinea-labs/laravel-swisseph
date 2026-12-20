<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Data;

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\Frame\BodyPosition;
use DivineaLabs\Swisseph\Data\Frame\BodyRef;
use DivineaLabs\Swisseph\Data\Frame\FrameContext;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Data\Frame\HouseCusps;
use DivineaLabs\Swisseph\Data\Frame\Obliquity;
use DivineaLabs\Swisseph\Enums\PlanetBody;

final readonly class AstroTimeFrame
{
    /**
     * @param  float  $deltaT  TT − UT in seconds (julianDayEt − julianDayUt in days × 86400)
     * @param  ?float  $siderealTime  local apparent sidereal time in hours [0, 24); null without a location
     * @param  ?float  $equationOfTime  local apparent minus local mean time, in seconds
     * @param  array<string, BodyPosition>  $bodies  keyed by BodyRef::key()
     */
    public function __construct(
        public Carbon $at,
        public float $julianDayUt,
        public float $julianDayEt,
        public float $deltaT,
        public ?GeoPosition $location,
        public FrameContext $context,
        public Obliquity $obliquity,
        public ?float $siderealTime,
        public ?float $equationOfTime,
        public array $bodies,
        public ?HouseCusps $houses,
    ) {}

    public function body(PlanetBody|string $keyOrBody): ?BodyPosition
    {
        $key = $keyOrBody instanceof PlanetBody ? BodyRef::planet($keyOrBody)->key() : $keyOrBody;

        return $this->bodies[$key] ?? null;
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'at' => $this->at->format('Y-m-d\TH:i:s.uP'),
            'julian_day_ut' => $this->julianDayUt,
            'julian_day_et' => $this->julianDayEt,
            'delta_t' => $this->deltaT,
            'location' => $this->location?->toArray(),
            'context' => $this->context->toArray(),
            'obliquity' => $this->obliquity->toArray(),
            'sidereal_time' => $this->siderealTime,
            'equation_of_time' => $this->equationOfTime,
            'bodies' => array_map(static fn (BodyPosition $b): array => $b->toArray(), $this->bodies),
            'houses' => $this->houses?->toArray(),
        ];
    }
}
