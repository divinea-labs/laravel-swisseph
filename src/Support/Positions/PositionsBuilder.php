<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Positions;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use Carbon\CarbonInterval;
use DivineaLabs\Swisseph\Data\AstroTimeFrame;
use DivineaLabs\Swisseph\Data\AstroTimeSeries;
use DivineaLabs\Swisseph\Data\Frame\BodyRef;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\Asteroid;
use DivineaLabs\Swisseph\Enums\FixedStar;
use DivineaLabs\Swisseph\Enums\GauquelinMethod;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\NodesMethod;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Relation;
use DivineaLabs\Swisseph\Enums\Section;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Exceptions\InvalidPlanetBodyForPlanetocentricCalculationException;
use DivineaLabs\Swisseph\Exceptions\InvalidPlanetBodySelectionException;
use DivineaLabs\Swisseph\Exceptions\InvalidStepCountException;
use DivineaLabs\Swisseph\Exceptions\LocationNotSetException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Positions\PositionsRequest;
use DivineaLabs\Swisseph\Native\Positions\PositionsService;
use Generator;
use InvalidArgumentException;

/**
 * Positions of bodies at one instant (get()) or at a fixed step (series() then getSeries() or
 * cursor()), computed by the library through PositionsService.
 *
 * Every setter returns the builder. Settings that need each other (a location for houses,
 * horizontal coordinates or a topocentric observer; houses for house positions) are checked when
 * the computation starts, so they can be set in any order.
 */
class PositionsBuilder
{
    private ?Carbon $at = null;

    private ?GeoPosition $location = null;

    /** @var array<string, BodyRef> by key, in selection order */
    private array $bodies = [];

    private ObserverPosition $observer = ObserverPosition::GEOCENTRIC;

    private ?PlanetBody $center = null;

    private ?Sidereal $sidereal = null;

    /** @var ?array{0: float, 1: float} reference date (JD UT) and ayanamsha there */
    private ?array $customAyanamsha = null;

    /** @var array<string, Section> */
    private array $sections = [];

    private ?HouseSystems $houses = null;

    /** @var ?array{pressure: float, temperature: float} */
    private ?array $atmosphere = null;

    /** @var ?array{0: BodyRef, 1: 'difference'|'midpoint'} */
    private ?array $relation = null;

    private ?CalculationOptions $options = null;

    private NodesMethod $nodesMethod = NodesMethod::MEAN;

    private GauquelinMethod $gauquelinMethod = GauquelinMethod::WITH_LATITUDE;

    private int $count = 1;

    private float $stepDays = 0.0;

    public function __construct(private readonly PositionsService $service) {}

    /**
     * The instant to compute (the first frame of a series). A string is read in $timezone (UTC
     * when null). A Carbon instance is already an instant: $timezone does not change it (frames
     * are in UTC whatever the zone), so it is not used. Default: now.
     */
    public function at(CarbonInterface|string $dateTime, ?string $timezone = null): static
    {
        $this->at = is_string($dateTime)
            ? Carbon::parse($dateTime, $timezone ?? 'UTC')->utc()
            : Carbon::instance($dateTime)->utc();

        return $this;
    }

    /** The observer's place; elevation in metres above sea level. */
    public function location(float $latitude, float $longitude, float $elevation = 0.0, ?string $place = null): static
    {
        $this->location = GeoPosition::validated($latitude, $longitude, $elevation, $place);

        return $this;
    }

    /**
     * Bodies to compute, added in call order to the stars, asteroids and moons selected so far.
     * With no selection at all the default set is computed (PositionsRequest::defaultBodies()).
     */
    public function bodies(PlanetBody ...$bodies): static
    {
        foreach ($bodies as $body) {
            $this->select(BodyRef::planet($body));
        }

        return $this;
    }

    /** Fixed stars by FixedStar case or any catalog name of the library's star file. */
    public function stars(FixedStar|string ...$stars): static
    {
        foreach ($stars as $star) {
            $name = $star instanceof FixedStar ? $star->value : trim($star);
            if ($name === '') {
                throw InvalidPlanetBodySelectionException::emptyStarName();
            }
            $this->select(BodyRef::star($name));
        }

        return $this;
    }

    /** Asteroids by Asteroid case or MPC number (the ephemeris file se<number>s.se1 must exist). */
    public function asteroids(Asteroid|int ...$numbers): static
    {
        foreach ($numbers as $number) {
            $number = $number instanceof Asteroid ? $number->value : $number;
            if ($number <= 0) {
                throw InvalidPlanetBodySelectionException::nonPositiveNumber('asteroid', $number);
            }
            $this->select(BodyRef::asteroid($number));
        }

        return $this;
    }

    /** Planetary moons by their library number, e.g. 9501 for Io. */
    public function planetaryMoons(int ...$numbers): static
    {
        foreach ($numbers as $number) {
            if ($number <= 0) {
                throw InvalidPlanetBodySelectionException::nonPositiveNumber('planetary moon', $number);
            }
            $this->select(BodyRef::planetaryMoon($number));
        }

        return $this;
    }

    /** Where the positions are seen from; the planetocentric observer needs its centre body. */
    public function observer(ObserverPosition $position, ?PlanetBody $center = null): static
    {
        if ($position === ObserverPosition::PLANETOCENTRIC && $center === null) {
            throw new InvalidPlanetBodyForPlanetocentricCalculationException;
        }
        if ($position !== ObserverPosition::PLANETOCENTRIC && $center !== null) {
            throw new InvalidArgumentException('A centre body is only used by the planetocentric observer.');
        }

        $this->observer = $position;
        $this->center = $center;

        return $this;
    }

    /** Sidereal positions in the given mode; replaces a custom ayanamsha. */
    public function sidereal(Sidereal $mode): static
    {
        $this->sidereal = $mode;
        $this->customAyanamsha = null;

        return $this;
    }

    /**
     * Sidereal positions with a custom ayanamsha: its value in degrees at a reference date
     * (Julian day, UT). Replaces a sidereal mode.
     */
    public function siderealCustom(float $t0JulianDay, float $ayanamshaAtT0): static
    {
        $this->customAyanamsha = [$t0JulianDay, $ayanamshaAtT0];
        $this->sidereal = null;

        return $this;
    }

    /** Sections computed beyond the ecliptic position, which is always there. */
    public function with(Section ...$sections): static
    {
        foreach ($sections as $section) {
            $this->sections[$section->value] = $section;
        }

        return $this;
    }

    /** House cusps and angles of the given system (null: config swisseph.default_house_system). */
    public function houses(?HouseSystems $system = null): static
    {
        $this->houses = $system ?? self::configuredHouseSystem();

        return $this;
    }

    /** How Section::NODES computes the nodes and apsides; default NodesMethod::MEAN. */
    public function nodesMethod(NodesMethod $method): static
    {
        $this->nodesMethod = $method;

        return $this;
    }

    /** How Section::GAUQUELIN places the bodies in the sectors; default GauquelinMethod::WITH_LATITUDE. */
    public function gauquelinMethod(GauquelinMethod $method): static
    {
        $this->gauquelinMethod = $method;

        return $this;
    }

    /**
     * Pressure (hPa) and temperature (°C) for the refraction of Section::HORIZONTAL and of the
     * refracted Gauquelin rise/set methods. Both are required and checked: a finite pressure
     * >= 0 and a finite temperature >= -273.15 °C, else InvalidArgumentException. At 0 hPa the
     * library estimates the pressure from the location's elevation. These are physical bounds
     * only: the library's refraction formula (swe_azalt(), Sinclair) loses meaning well before
     * them, below about -160 °C.
     */
    public function atmosphere(float $pressureHpa, float $temperatureC): static
    {
        if (! is_finite($pressureHpa) || $pressureHpa < 0.0) {
            throw new InvalidArgumentException("Atmospheric pressure must be a finite number of hPa >= 0, got {$pressureHpa}.");
        }
        if (! is_finite($temperatureC) || $temperatureC < -273.15) {
            throw new InvalidArgumentException("Temperature must be a finite number of °C >= -273.15, got {$temperatureC}.");
        }

        $this->atmosphere = ['pressure' => $pressureHpa, 'temperature' => $temperatureC];

        return $this;
    }

    /** Ecliptic and equatorial positions as the difference to, or the midpoint with, $reference. */
    public function relativeTo(PlanetBody $reference, Relation $relation): static
    {
        $this->relation = [BodyRef::planet($reference), $relation->value];

        return $this;
    }

    /** Ephemeris and corrections; default: CalculationOptions::fromConfig(). */
    public function options(CalculationOptions $options): static
    {
        $this->options = $options;

        return $this;
    }

    /**
     * $count frames from at(), $step apart: a CarbonInterval of fixed length (days, hours,
     * minutes…; not months or years) or a number of days. A negative step goes back in time;
     * a step shorter than a microsecond (frame times are rounded to it), zero included, is only
     * accepted for one frame.
     */
    public function series(int $count, CarbonInterval|float $step): static
    {
        if ($count < 1) {
            throw InvalidStepCountException::mustBePositive($count);
        }

        if ($step instanceof CarbonInterval) {
            if ($step->y !== 0 || $step->m !== 0) {
                throw new InvalidArgumentException('A series step must have a fixed length: months and years vary, use days.');
            }
            $step = $step->totalSeconds / 86400.0;
        }
        if (! is_finite($step)) {
            throw new InvalidArgumentException('A series step must be a finite number of days.');
        }
        // frame times are start + round(n·step) microseconds: a shorter step repeats an instant
        // (the tolerance keeps a step of 1e-6 / 86400 days, a microsecond less a rounding error)
        if ($count > 1 && abs($step * 86_400_000_000.0) < 1.0 - 1e-9) {
            throw new InvalidArgumentException("A series of {$count} frames needs a step of at least a microsecond: a shorter step repeats the same instant.");
        }

        $this->count = $count;
        $this->stepDays = $step;

        return $this;
    }

    /** The frame at at(). */
    public function get(): AstroTimeFrame
    {
        return $this->service->frame($this->request());
    }

    /** Every frame of series() (one frame without it). */
    public function getSeries(): AstroTimeSeries
    {
        return new AstroTimeSeries(iterator_to_array($this->cursor(), false));
    }

    /**
     * The frames of series() one at a time, computed as they are consumed: memory stays flat
     * however long the series. The request is validated here, before the first frame.
     *
     * @return Generator<int, AstroTimeFrame>
     */
    public function cursor(): Generator
    {
        return $this->service->frames($this->request(), $this->count, $this->stepDays);
    }

    private function select(BodyRef $body): void
    {
        $this->bodies[$body->key()] ??= $body;
    }

    private function request(): PositionsRequest
    {
        $this->validate();

        return new PositionsRequest(
            at: $this->at ?? Carbon::now('UTC'),
            bodies: $this->bodies !== [] ? array_values($this->bodies) : PositionsRequest::defaultBodies(),
            location: $this->location,
            observer: $this->observer,
            center: $this->center,
            sidereal: $this->sidereal,
            ayanT0: $this->customAyanamsha[0] ?? null,
            ayan0: $this->customAyanamsha[1] ?? null,
            sections: array_values($this->sections),
            houses: $this->houses,
            options: $this->options ?? CalculationOptions::fromConfig(),
            relation: $this->relation,
            atmosphere: $this->atmosphere,
            nodesMethod: $this->nodesMethod,
            gauquelinMethod: $this->gauquelinMethod,
        );
    }

    private function validate(): void
    {
        if ($this->location === null) {
            $needs = match (true) {
                isset($this->sections[Section::HORIZONTAL->value]) => 'Horizontal coordinates',
                isset($this->sections[Section::HOUSE_POSITION->value]) => 'House positions',
                isset($this->sections[Section::GAUQUELIN->value]) => 'Gauquelin sectors',
                $this->houses !== null => 'Houses',
                $this->observer === ObserverPosition::TOPOCENTRIC => 'Topocentric positions',
                default => null,
            };
            if ($needs !== null) {
                throw LocationNotSetException::for($needs);
            }
        }

        if ($this->houses === null && isset($this->sections[Section::HOUSE_POSITION->value])) {
            throw new InvalidArgumentException('House positions need a house system: call houses() first.');
        }
    }

    /** The house system of config swisseph.default_house_system; throws InvalidArgumentException when unknown. */
    public static function configuredHouseSystem(): HouseSystems
    {
        $default = config('swisseph.default_house_system') ?? HouseSystems::PLACIDUS->value;
        if ($default instanceof HouseSystems) {
            return $default;
        }

        return HouseSystems::tryFrom(is_scalar($default) ? (string) $default : '') ?? throw new InvalidArgumentException(sprintf(
            'Unknown swisseph.default_house_system "%s" (SWISSEPH_HOUSESYSTEM): expected one of %s.',
            is_scalar($default) ? (string) $default : get_debug_type($default),
            implode(', ', array_map(static fn (HouseSystems $s): string => $s->value, HouseSystems::cases())),
        ));
    }
}
