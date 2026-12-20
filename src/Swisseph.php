<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph;

use Carbon\CarbonInterface;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Data\HousePosition;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\HousePositionService;
use DivineaLabs\Swisseph\Support\Crossings\CrossingsBuilder;
use DivineaLabs\Swisseph\Support\Eclipses\EclipsesBuilder;
use DivineaLabs\Swisseph\Support\Heliacal\HeliacalBuilder;
use DivineaLabs\Swisseph\Support\Meridian\MeridianTransitBuilder;
use DivineaLabs\Swisseph\Support\Occultations\OccultationsBuilder;
use DivineaLabs\Swisseph\Support\OrbitalElements\OrbitalElementsBuilder;
use DivineaLabs\Swisseph\Support\Positions\PositionsBuilder;
use DivineaLabs\Swisseph\Support\Rising\RisingsBuilder;

class Swisseph
{
    public function positions(): PositionsBuilder
    {
        return app(PositionsBuilder::class);
    }

    public function risings(): RisingsBuilder
    {
        return app(RisingsBuilder::class);
    }

    public function eclipses(): EclipsesBuilder
    {
        return app(EclipsesBuilder::class);
    }

    public function occultations(): OccultationsBuilder
    {
        return app(OccultationsBuilder::class);
    }

    public function meridianTransits(): MeridianTransitBuilder
    {
        return app(MeridianTransitBuilder::class);
    }

    public function orbitalElements(): OrbitalElementsBuilder
    {
        return app(OrbitalElementsBuilder::class);
    }

    public function heliacal(): HeliacalBuilder
    {
        return app(HeliacalBuilder::class);
    }

    public function crossings(): CrossingsBuilder
    {
        return app(CrossingsBuilder::class);
    }

    /**
     * The house of an ecliptic point of date (degrees; sidereal with $sidereal, which then gets the
     * ayanamsha added back: the house is the one of the same tropical point) at $at and $location:
     * 1.0 ≤ value < 13.0 (< 37.0 for Gauquelin sectors). A system the library cannot compute at
     * the latitude falls back to Porphyry, reported in HousePosition::$used.
     *
     * @param  ?CalculationOptions  $options  null: CalculationOptions::fromConfig()
     */
    public function housePosition(float $eclipticLongitude, float $eclipticLatitude, CarbonInterface $at, GeoPosition $location, HouseSystems $system, ?Sidereal $sidereal = null, ?CalculationOptions $options = null): HousePosition
    {
        return app(HousePositionService::class)->at($eclipticLongitude, $eclipticLatitude, $at, $location, $system, $sidereal, $options);
    }
}
