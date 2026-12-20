<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\OrbitalElements;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use DivineaLabs\Swisseph\Data\OrbitalElementsData;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Exceptions\OrbitalElementsBodyNotSetException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\OrbitalElementsService;
use DivineaLabs\Swisseph\Support\Calendar;

/** Osculating orbital elements of a body at an instant, computed by the library through OrbitalElementsService. */
final class OrbitalElementsBuilder
{
    private ?PlanetBody $body = null;

    private ?Carbon $from = null;

    private ?CalculationOptions $options = null;

    public function __construct(private readonly OrbitalElementsService $service) {}

    /** A planet, the Moon, the Earth (its barycentre with the Moon), an asteroid or a fictitious body. */
    public function forBody(PlanetBody $body): self
    {
        OrbitalElementsService::assertSupported($body);
        $this->body = $body;

        return $this;
    }

    /** The instant of the elements: a string is read as UTC; a Carbon instance carries its own time zone. Default: now. */
    public function from(CarbonInterface|string $dateTime): self
    {
        $this->from = is_string($dateTime)
            ? Carbon::parse($dateTime, 'UTC')
            : Carbon::instance($dateTime)->utc();

        return $this;
    }

    /** The ephemeris to use (only its ephemeris applies); default: CalculationOptions::fromConfig(). */
    public function options(CalculationOptions $options): self
    {
        $this->options = $options;

        return $this;
    }

    public function get(): OrbitalElementsData
    {
        if ($this->body === null) {
            throw OrbitalElementsBodyNotSetException::make();
        }

        return $this->service->elements(
            $this->body,
            Calendar::julianDay($this->from ?? Carbon::now('UTC')),
            $this->options ?? CalculationOptions::fromConfig(),
        );
    }
}
