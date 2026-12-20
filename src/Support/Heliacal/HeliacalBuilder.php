<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Heliacal;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Data\HeliacalCollection;
use DivineaLabs\Swisseph\Enums\FixedStar;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Exceptions\HeliacalTargetNotSetException;
use DivineaLabs\Swisseph\Exceptions\InvalidStepCountException;
use DivineaLabs\Swisseph\Exceptions\LocationNotSetException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Events\HeliacalService;
use DivineaLabs\Swisseph\Support\Calendar;
use InvalidArgumentException;

/**
 * Heliacal events (first and last visibility near the Sun) of the Moon, a planet from Mercury to
 * Neptune or a fixed star, seen from a place, computed by the library through HeliacalService:
 * count() visibility cycles from an instant on.
 */
final class HeliacalBuilder
{
    private PlanetBody|string|null $target = null;

    private ?GeoPosition $location = null;

    private ?Carbon $from = null;

    private int $count = 1;

    /** @var array{0: float, 1: float, 2: float, 3: float} pressure, temperature, humidity, visual range (swetest's defaults) */
    private array $atmosphere = [1013.25, 15.0, 40.0, 0.0];

    /** @var array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float} age, Snellen ratio, binocular, magnification, aperture, transmission (0: the library's defaults) */
    private array $observer = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0];

    private ?CalculationOptions $options = null;

    public function __construct(private readonly HeliacalService $service) {}

    /** The Moon or a planet from Mercury to Neptune. */
    public function forBody(PlanetBody $body): self
    {
        HeliacalService::assertSupported($body);
        $this->target = $body;

        return $this;
    }

    /** A fixed star by name (as in sefstars.txt). */
    public function forStar(FixedStar|string $name): self
    {
        $name = trim($name instanceof FixedStar ? $name->value : $name);
        if ($name === '') {
            throw new InvalidArgumentException('A fixed star name must not be empty.');
        }
        $this->target = $name;

        return $this;
    }

    /** The observer's place; elevation in metres above sea level. */
    public function location(float $latitude, float $longitude, float $elevation = 0.0): self
    {
        $this->location = GeoPosition::validated($latitude, $longitude, $elevation);

        return $this;
    }

    /**
     * The search start: the first event after it. A string is read as UTC; a Carbon instance
     * carries its own time zone. Default: now.
     */
    public function from(CarbonInterface|string $dateTime): self
    {
        $this->from = is_string($dateTime)
            ? Carbon::parse($dateTime, 'UTC')
            : Carbon::instance($dateTime)->utc();

        return $this;
    }

    /** The number of visibility cycles (default 1); see HeliacalService for the events of a cycle. */
    public function count(int $count): self
    {
        if ($count < 1) {
            throw InvalidStepCountException::mustBePositive($count);
        }
        $this->count = $count;

        return $this;
    }

    /**
     * Pressure (hPa; 0 estimates it from the elevation), temperature (°C), relative humidity (%)
     * and visual range (km; 0 derives the extinction from the other values).
     * Default: 1013.25 hPa, 15 °C, 40 %, 0.
     */
    public function atmosphere(float $pressureHpa, float $temperatureC, float $humidityPercent = 40.0, float $visualRangeKm = 0.0): self
    {
        if (! is_finite($pressureHpa) || $pressureHpa < 0.0) {
            throw new InvalidArgumentException("Atmospheric pressure must be a finite number of hPa >= 0, got {$pressureHpa}.");
        }
        if (! is_finite($temperatureC) || $temperatureC < -273.15) {
            throw new InvalidArgumentException("Temperature must be a finite number of °C >= -273.15, got {$temperatureC}.");
        }
        if (! is_finite($humidityPercent) || $humidityPercent < 0.0 || $humidityPercent > 100.0) {
            throw new InvalidArgumentException("Relative humidity must be a finite percentage from 0 to 100, got {$humidityPercent}.");
        }
        if (! is_finite($visualRangeKm) || $visualRangeKm < 0.0) {
            throw new InvalidArgumentException("The visual range must be a finite number of km >= 0, got {$visualRangeKm}.");
        }
        $this->atmosphere = [$pressureHpa, $temperatureC, $humidityPercent, $visualRangeKm];

        return $this;
    }

    /** The observer's age (years) and Snellen ratio (visual acuity; 0: the library's defaults). */
    public function withObserver(float $age, float $sn): self
    {
        $this->observer[0] = $age;
        $this->observer[1] = $sn;

        return $this;
    }

    /**
     * Observer and optical instrument: age, Snellen ratio, binocular or monocular, magnification
     * (0: naked eye), aperture (mm) and transmission.
     */
    public function withOptics(
        float $age,
        float $sn,
        bool $binocular,
        float $magnification,
        float $diameter,
        float $transmission
    ): self {
        $this->observer = [$age, $sn, $binocular ? 1.0 : 0.0, $magnification, $diameter, $transmission];

        return $this;
    }

    /** The ephemeris to use (only its ephemeris applies); default: CalculationOptions::fromConfig(). */
    public function options(CalculationOptions $options): self
    {
        $this->options = $options;

        return $this;
    }

    public function get(): HeliacalCollection
    {
        if ($this->location === null) {
            throw LocationNotSetException::for('Heliacal events');
        }
        if ($this->target === null) {
            throw HeliacalTargetNotSetException::make();
        }

        return new HeliacalCollection(events: $this->service->events(
            $this->target,
            Calendar::julianDay($this->from ?? Carbon::now('UTC')),
            $this->location,
            $this->count,
            $this->atmosphere,
            $this->observer,
            $this->options ?? CalculationOptions::fromConfig(),
        ));
    }
}
