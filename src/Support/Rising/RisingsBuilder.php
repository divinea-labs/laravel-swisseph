<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Rising;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Data\RiseSetBatchResult;
use DivineaLabs\Swisseph\Data\RiseSetEvent;
use DivineaLabs\Swisseph\Data\RiseSetResult;
use DivineaLabs\Swisseph\Enums\DiscMode;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\RiseSetEventType;
use DivineaLabs\Swisseph\Exceptions\LocationNotSetException;
use DivineaLabs\Swisseph\Exceptions\RiseSetNotFoundException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Events\RiseTransitService;
use DivineaLabs\Swisseph\Support\Calendar;
use InvalidArgumentException;

/**
 * The rises and settings of a body during one day, computed by the library through
 * RiseTransitService.
 *
 * The day is a UTC day (at() without a time zone, or 'UTC'), or a local day in a time
 * zone, from its local midnight to the next. The time of day given is ignored. Events come in
 * time order; a day may have a rise without a setting or none at all (the Moon skips one about
 * once a month, the Sun in the polar night).
 */
class RisingsBuilder
{
    private ?string $date = null;

    /** null: a UTC day */
    private ?string $timezone = null;

    private ?GeoPosition $location = null;

    private DiscMode $discMode = DiscMode::BOTTOM;

    private bool $refraction = true;

    /** swetest's default atmosphere */
    private float $pressure = 1013.25;

    private float $temperature = 15.0;

    private ?CalculationOptions $options = null;

    private PlanetBody $body = PlanetBody::SUN;

    public function __construct(private readonly RiseTransitService $service) {}

    /** The body of get() (default: the Sun). */
    public function body(PlanetBody $body): self
    {
        $this->body = $body;

        return $this;
    }

    /**
     * The day: a UTC day without $timezone (or with 'UTC'), otherwise the local day in $timezone.
     * A string is read in $timezone (UTC when null; a string with its own offset is that instant,
     * converted to $timezone); a Carbon instance is converted to it. Default: today, UTC.
     */
    public function at(CarbonInterface|string $dateTime, ?string $timezone = null): self
    {
        $timezone = $timezone === 'UTC' ? null : $timezone;
        $at = is_string($dateTime)
            ? Carbon::parse($dateTime, $timezone ?? 'UTC')->setTimezone($timezone ?? 'UTC')
            : Carbon::instance($dateTime)->setTimezone($timezone ?? 'UTC');

        $this->date = $at->format('Y-m-d');
        $this->timezone = $timezone;

        return $this;
    }

    /** The observer's place; elevation in metres above sea level. */
    public function location(float $latitude, float $longitude, float $elevation = 0.0): self
    {
        $this->location = GeoPosition::validated($latitude, $longitude, $elevation);

        return $this;
    }

    /** Which point of the disc rises: the bottom limb (default), the centre, or the Hindu rule. */
    public function discMode(DiscMode $mode): self
    {
        $this->discMode = $mode;

        return $this;
    }

    /** Rise and set at the geometric horizon, without atmospheric refraction. */
    public function withoutRefraction(): self
    {
        $this->refraction = false;

        return $this;
    }

    /**
     * Pressure (hPa; 0 estimates it from the elevation) and temperature (°C) for the refraction.
     * Default: 1013.25 hPa, 15 °C.
     */
    public function atmosphere(float $pressureHpa, float $temperatureC): self
    {
        if (! is_finite($pressureHpa) || $pressureHpa < 0.0) {
            throw new InvalidArgumentException("Atmospheric pressure must be a finite number of hPa >= 0, got {$pressureHpa}.");
        }
        if (! is_finite($temperatureC) || $temperatureC < -273.15) {
            throw new InvalidArgumentException("Temperature must be a finite number of °C >= -273.15, got {$temperatureC}.");
        }

        $this->pressure = $pressureHpa;
        $this->temperature = $temperatureC;

        return $this;
    }

    /** The ephemeris to use (only its ephemeris applies); default: CalculationOptions::fromConfig(). */
    public function options(CalculationOptions $options): self
    {
        $this->options = $options;

        return $this;
    }

    /**
     * The rises and settings of the body (body(), default the Sun) during the day. In strict mode
     * a day without either throws RiseSetNotFoundException.
     */
    public function get(bool $strict = false): RiseSetResult
    {
        return $this->compute($this->body, $strict);
    }

    /**
     * get() for each of $bodies, keyed by PlanetBody value.
     *
     * @param  list<PlanetBody>  $bodies
     */
    public function getMany(array $bodies, bool $strict = false): RiseSetBatchResult
    {
        $results = [];
        foreach ($bodies as $body) {
            $results[$body->value] = $this->compute($body, $strict);
        }

        return new RiseSetBatchResult(results: $results);
    }

    private function compute(PlanetBody $body, bool $strict): RiseSetResult
    {
        if ($this->location === null) {
            throw LocationNotSetException::for('Rise and set times');
        }
        $zone = $this->timezone ?? 'UTC';
        $date = $this->date ?? Carbon::now('UTC')->format('Y-m-d');
        $dayStart = Carbon::parse($date, $zone)->startOfDay();
        $dayEnd = $dayStart->copy()->addDay(); // 23 or 25 hours on a daylight saving change

        $pairs = $this->service->riseSets(
            $body,
            Calendar::julianDay($dayStart),
            Calendar::julianDay($dayEnd),
            $this->location,
            RiseTransitService::riseFlags($this->discMode, $this->refraction),
            $this->pressure,
            $this->temperature,
            $this->options ?? CalculationOptions::fromConfig(),
        );

        $events = [];
        foreach ($pairs as $pair) {
            foreach ([[RiseSetEventType::RISE, $pair['rise']], [RiseSetEventType::SET, $pair['set']]] as [$type, $jd]) {
                if ($jd === null) {
                    continue;
                }
                $at = Calendar::fromJulianDay($jd);
                if ($at->copy()->setTimezone($zone)->format('Y-m-d') !== $date) {
                    continue; // the search runs past the end of the day
                }
                $events[] = $this->timezone === null
                    ? RiseSetEvent::utcOnly($body, $type, $at)
                    : RiseSetEvent::withTimezone($body, $type, $at, $this->timezone);
            }
        }

        if ($strict && $events === []) {
            throw $this->timezone === null
                ? RiseSetNotFoundException::forUtcDate($body, $date)
                : RiseSetNotFoundException::forLocalDate($body, $date, $this->timezone);
        }

        $types = array_map(static fn (RiseSetEvent $e): RiseSetEventType => $e->type, $events);

        return new RiseSetResult(
            body: $body,
            utcDate: $dayStart->copy()->utc()->format('Y-m-d'),
            localDate: $this->timezone === null ? null : $date,
            timezone: $this->timezone,
            latitude: $this->location->latitude,
            longitude: $this->location->longitude,
            elevation: $this->location->elevation,
            discMode: $this->discMode,
            events: $events,
            riseFound: in_array(RiseSetEventType::RISE, $types, true),
            setFound: in_array(RiseSetEventType::SET, $types, true),
        );
    }
}
