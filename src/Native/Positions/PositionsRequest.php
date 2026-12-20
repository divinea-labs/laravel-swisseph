<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native\Positions;

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\Frame\BodyRef;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\GauquelinMethod;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\NodesMethod;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Section;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Native\CalculationOptions;

/**
 * Everything PositionsService needs for one frame (or the first frame of a series), already
 * validated by the builder. Immutable; later tasks add fields with defaults.
 *
 * @internal
 */
final readonly class PositionsRequest
{
    /**
     * @param  list<BodyRef>  $bodies  in output order
     * @param  ?PlanetBody  $center  the centre body when $observer is PLANETOCENTRIC
     * @param  ?float  $ayanT0  custom ayanamsha: reference date (Julian day, UT: swetest -sidudef…,jdisut)
     * @param  ?float  $ayan0  custom ayanamsha: value at $ayanT0 (degrees); set both or neither, and no $sidereal
     * @param  list<Section>  $sections  sections beyond the ecliptic position, which is always computed
     * @param  ?array{0: BodyRef, 1: 'difference'|'midpoint'}  $relation  applied to the ecliptic and equatorial coordinates
     * @param  ?array{pressure: float, temperature: float}  $atmosphere  for the refraction of Section::HORIZONTAL
     *                                                                   and of the refracted Gauquelin rise/set
     *                                                                   methods (hPa, °C); null = 1013.25 hPa, 15 °C
     * @param  NodesMethod  $nodesMethod  for Section::NODES
     * @param  GauquelinMethod  $gauquelinMethod  for Section::GAUQUELIN
     */
    public function __construct(
        public Carbon $at,
        public array $bodies,
        public ?GeoPosition $location = null,
        public ObserverPosition $observer = ObserverPosition::GEOCENTRIC,
        public ?PlanetBody $center = null,
        public ?Sidereal $sidereal = null,
        public ?float $ayanT0 = null,
        public ?float $ayan0 = null,
        public array $sections = [],
        public ?HouseSystems $houses = null,
        public CalculationOptions $options = new CalculationOptions,
        public ?array $relation = null,
        public ?array $atmosphere = null,
        public NodesMethod $nodesMethod = NodesMethod::MEAN,
        public GauquelinMethod $gauquelinMethod = GauquelinMethod::WITH_LATITUDE,
    ) {}

    /**
     * The bodies computed when none are selected: swetest's default set (-pd), Sun to Pluto,
     * mean and true node, mean apogee (Lilith).
     *
     * @return list<BodyRef>
     */
    public static function defaultBodies(): array
    {
        return array_map(BodyRef::planet(...), [
            PlanetBody::SUN, PlanetBody::MOON, PlanetBody::MERCURY, PlanetBody::VENUS, PlanetBody::MARS,
            PlanetBody::JUPITER, PlanetBody::SATURN, PlanetBody::URANUS, PlanetBody::NEPTUNE, PlanetBody::PLUTO,
            PlanetBody::MEAN_NODE, PlanetBody::TRUE_NODE, PlanetBody::MEAN_APOG,
        ]);
    }
}
