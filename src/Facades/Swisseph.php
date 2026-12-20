<?php

namespace DivineaLabs\Swisseph\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @mixin \DivineaLabs\Swisseph\Swisseph
 *
 * @method static \DivineaLabs\Swisseph\Support\Positions\PositionsBuilder positions()
 * @method static \DivineaLabs\Swisseph\Support\Rising\RisingsBuilder risings()
 * @method static \DivineaLabs\Swisseph\Support\Eclipses\EclipsesBuilder eclipses()
 * @method static \DivineaLabs\Swisseph\Support\Occultations\OccultationsBuilder occultations()
 * @method static \DivineaLabs\Swisseph\Support\Meridian\MeridianTransitBuilder meridianTransits()
 * @method static \DivineaLabs\Swisseph\Support\OrbitalElements\OrbitalElementsBuilder orbitalElements()
 * @method static \DivineaLabs\Swisseph\Support\Heliacal\HeliacalBuilder heliacal()
 * @method static \DivineaLabs\Swisseph\Support\Crossings\CrossingsBuilder crossings()
 * @method static \DivineaLabs\Swisseph\Data\HousePosition housePosition(float $eclipticLongitude, float $eclipticLatitude, \Carbon\CarbonInterface $at, \DivineaLabs\Swisseph\Data\Frame\GeoPosition $location, \DivineaLabs\Swisseph\Enums\HouseSystems $system, ?\DivineaLabs\Swisseph\Enums\Sidereal $sidereal = null, ?\DivineaLabs\Swisseph\Native\CalculationOptions $options = null)
 */
class Swisseph extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'swisseph';
    }
}
