<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Occultations;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Data\OccultationCollection;
use DivineaLabs\Swisseph\Enums\FixedStar;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Exceptions\InvalidStepCountException;
use DivineaLabs\Swisseph\Exceptions\OccultationTargetNotSetException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Events\OccultationService;
use DivineaLabs\Swisseph\Support\Calendar;

/**
 * Occultations of a fixed star or a body by the Moon from an instant on (or back from it),
 * anywhere on the Earth or seen from a place; computed by the library through
 * OccultationService.
 */
final class OccultationsBuilder
{
    /** A fixed star or a body: the last one set. */
    private PlanetBody|string|null $target = null;

    /** null: anywhere on the Earth */
    private ?GeoPosition $local = null;

    private ?Carbon $from = null;

    private int $count = 1;

    private bool $backward = false;

    private ?CalculationOptions $options = null;

    public function __construct(private readonly OccultationService $service) {}

    public function forStar(FixedStar|string $name): self
    {
        $this->target = $name instanceof FixedStar ? $name->value : $name;

        return $this;
    }

    public function forBody(PlanetBody $body): self
    {
        $this->target = $body;

        return $this;
    }

    /** Occultations anywhere on the Earth (default). */
    public function global(): self
    {
        $this->local = null;

        return $this;
    }

    /** Occultations seen from a place; elevation in metres above sea level. */
    public function local(float $latitude, float $longitude, float $elevation = 0.0): self
    {
        $this->local = GeoPosition::validated($latitude, $longitude, $elevation);

        return $this;
    }

    /**
     * The search start. A string is read as UTC; a Carbon instance carries its own time zone.
     * Default: now.
     */
    public function from(CarbonInterface|string $date): self
    {
        $this->from = is_string($date) ? Carbon::parse($date, 'UTC') : Carbon::instance($date)->utc();

        return $this;
    }

    /** The number of occultations (default 1). */
    public function count(int $count): self
    {
        if ($count < 1) {
            throw InvalidStepCountException::mustBePositive($count);
        }
        $this->count = $count;

        return $this;
    }

    /** Search back in time from the start: the latest occultation first. */
    public function backward(): self
    {
        $this->backward = true;

        return $this;
    }

    /** The ephemeris to use (only its ephemeris applies); default: CalculationOptions::fromConfig(). */
    public function options(CalculationOptions $options): self
    {
        $this->options = $options;

        return $this;
    }

    public function get(): OccultationCollection
    {
        if ($this->target === null) {
            throw OccultationTargetNotSetException::make();
        }

        $jdUt = Calendar::julianDay($this->from ?? Carbon::now('UTC'));
        $options = $this->options ?? CalculationOptions::fromConfig();

        return new OccultationCollection($this->local === null
            ? $this->service->global($this->target, $jdUt, $this->count, $this->backward, $options)
            : $this->service->local($this->target, $jdUt, $this->local, $this->count, $this->backward, $options));
    }
}
