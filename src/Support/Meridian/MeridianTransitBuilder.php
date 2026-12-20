<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Meridian;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Data\MeridianTransitCollection;
use DivineaLabs\Swisseph\Data\MeridianTransitData;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Exceptions\InvalidStepCountException;
use DivineaLabs\Swisseph\Exceptions\LocationNotSetException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Events\RiseTransitService;
use DivineaLabs\Swisseph\Support\Calendar;

/**
 * Upper (culmination) and lower meridian transits of a body from an instant on, computed by the
 * library through RiseTransitService: each upper transit with the lower transit after it.
 */
class MeridianTransitBuilder
{
    private PlanetBody $body = PlanetBody::SUN;

    private ?GeoPosition $location = null;

    private ?Carbon $from = null;

    private int $count = 1;

    private ?CalculationOptions $options = null;

    public function __construct(private readonly RiseTransitService $service) {}

    public function forBody(PlanetBody $body): self
    {
        $this->body = $body;

        return $this;
    }

    /** The observer's place; elevation in metres above sea level. */
    public function location(float $latitude, float $longitude, float $elevation = 0.0): self
    {
        $this->location = GeoPosition::validated($latitude, $longitude, $elevation);

        return $this;
    }

    /**
     * The search start: the first upper transit after it. A string is read as UTC; a Carbon
     * instance carries its own time zone. Default: now.
     */
    public function from(CarbonInterface|string $dateTime): self
    {
        $this->from = is_string($dateTime)
            ? Carbon::parse($dateTime, 'UTC')
            : Carbon::instance($dateTime)->utc();

        return $this;
    }

    /** The number of transits (default 1). */
    public function count(int $count): self
    {
        if ($count < 1) {
            throw InvalidStepCountException::mustBePositive($count);
        }
        $this->count = $count;

        return $this;
    }

    /** The ephemeris to use (only its ephemeris applies); default: CalculationOptions::fromConfig(). */
    public function options(CalculationOptions $options): self
    {
        $this->options = $options;

        return $this;
    }

    public function get(): MeridianTransitCollection
    {
        if ($this->location === null) {
            throw LocationNotSetException::for('Meridian transits');
        }

        $transits = $this->service->transits(
            $this->body,
            Calendar::julianDay($this->from ?? Carbon::now('UTC')),
            $this->location,
            $this->count,
            $this->options ?? CalculationOptions::fromConfig(),
        );

        return new MeridianTransitCollection(transits: array_map(function (array $t): MeridianTransitData {
            $upper = Calendar::fromJulianDay($t['upper']);

            return new MeridianTransitData(
                body: $this->body,
                upperTransitAt: $upper,
                lowerTransitAt: Calendar::fromJulianDay($t['lower']),
                date: $upper->format('Y-m-d'),
            );
        }, $transits));
    }
}
