<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Eclipses;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use DivineaLabs\Swisseph\Data\EclipseCollection;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\EclipseKind;
use DivineaLabs\Swisseph\Exceptions\EclipseKindNotSetException;
use DivineaLabs\Swisseph\Exceptions\InvalidEclipseFilterException;
use DivineaLabs\Swisseph\Exceptions\InvalidStepCountException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\Events\EclipseService;
use DivineaLabs\Swisseph\Support\Calendar;

/**
 * Solar or lunar eclipses from an instant on (or back from it), anywhere on the Earth or, for
 * solar eclipses, seen from a place; computed by the library through EclipseService.
 */
class EclipsesBuilder
{
    /** The library's type bit of each filter. */
    private const FILTER_BITS = [
        'onlyTotal' => C::SE_ECL_TOTAL,
        'onlyPartial' => C::SE_ECL_PARTIAL,
        'onlyAnnular' => C::SE_ECL_ANNULAR,
        'onlyHybrid' => C::SE_ECL_ANNULAR_TOTAL,
        'onlyPenumbral' => C::SE_ECL_PENUMBRAL,
        'onlyCentral' => C::SE_ECL_CENTRAL,
        'onlyNonCentral' => C::SE_ECL_NONCENTRAL,
    ];

    private ?EclipseKind $kind = null;

    /** null: anywhere on the Earth */
    private ?GeoPosition $local = null;

    private ?Carbon $from = null;

    private int $count = 1;

    private bool $backward = false;

    private ?CalculationOptions $options = null;

    /** @var list<string> the filter methods called, in order */
    private array $filters = [];

    public function __construct(private readonly EclipseService $service) {}

    public function solar(): static
    {
        $this->kind = EclipseKind::SOLAR;

        return $this;
    }

    public function lunar(): static
    {
        $this->kind = EclipseKind::LUNAR;

        return $this;
    }

    /** Eclipses anywhere on the Earth (default). */
    public function global(): static
    {
        $this->local = null;

        return $this;
    }

    /** Solar eclipses seen from a place; elevation in metres above sea level. */
    public function local(float $latitude, float $longitude, float $elevation = 0.0): static
    {
        $this->local = GeoPosition::validated($latitude, $longitude, $elevation);

        return $this;
    }

    /**
     * The search start. A string is read as UTC; a Carbon instance carries its own time zone.
     * Default: now.
     */
    public function from(CarbonInterface|string $date): static
    {
        $this->from = is_string($date) ? Carbon::parse($date, 'UTC') : Carbon::instance($date)->utc();

        return $this;
    }

    /** The number of eclipses (default 1). */
    public function count(int $count): static
    {
        if ($count < 1) {
            throw InvalidStepCountException::mustBePositive($count);
        }
        $this->count = $count;

        return $this;
    }

    /** Search back in time from the start: the latest eclipse first. */
    public function backward(): static
    {
        $this->backward = true;

        return $this;
    }

    /** The ephemeris to use (only its ephemeris applies); default: CalculationOptions::fromConfig(). */
    public function options(CalculationOptions $options): static
    {
        $this->options = $options;

        return $this;
    }

    public function onlyTotal(): static
    {
        return $this->addFilter('onlyTotal');
    }

    public function onlyPartial(): static
    {
        return $this->addFilter('onlyPartial');
    }

    public function onlyAnnular(): static
    {
        return $this->addFilter('onlyAnnular');
    }

    public function onlyHybrid(): static
    {
        return $this->addFilter('onlyHybrid');
    }

    public function onlyPenumbral(): static
    {
        return $this->addFilter('onlyPenumbral');
    }

    public function onlyCentral(): static
    {
        return $this->addFilter('onlyCentral');
    }

    public function onlyNonCentral(): static
    {
        return $this->addFilter('onlyNonCentral');
    }

    public function get(): EclipseCollection
    {
        if ($this->kind === null) {
            throw EclipseKindNotSetException::missing();
        }
        if ($this->kind === EclipseKind::LUNAR && $this->local !== null) {
            throw InvalidEclipseFilterException::lunarLocalUnsupported();
        }
        $this->validateFilters($this->kind);

        $jdUt = Calendar::julianDay($this->from ?? Carbon::now('UTC'));
        $types = $this->typeBits();
        $options = $this->options ?? CalculationOptions::fromConfig();

        $events = match (true) {
            $this->kind === EclipseKind::LUNAR => $this->service->lunarGlobal($jdUt, $this->count, $types, $this->backward, $options),
            $this->local !== null => $this->service->solarLocal($jdUt, $this->local, $this->count, $types, $this->backward, $options),
            default => $this->service->solarGlobal($jdUt, $this->count, $types, $this->backward, $options),
        };

        return new EclipseCollection($events);
    }

    private function addFilter(string $method): static
    {
        $this->filters[] = $method;

        return $this;
    }

    /** The filters as library type bits; the last of onlyCentral() / onlyNonCentral() wins. */
    private function typeBits(): int
    {
        $bits = 0;
        foreach ($this->filters as $method) {
            $bits = match ($method) {
                'onlyCentral' => $bits & ~C::SE_ECL_NONCENTRAL,
                'onlyNonCentral' => $bits & ~C::SE_ECL_CENTRAL,
                default => $bits,
            } | self::FILTER_BITS[$method];
        }

        return $bits;
    }

    private function validateFilters(EclipseKind $kind): void
    {
        $lunarValid = ['onlyTotal', 'onlyPartial', 'onlyPenumbral'];
        $solarValid = ['onlyTotal', 'onlyPartial', 'onlyAnnular', 'onlyHybrid', 'onlyCentral', 'onlyNonCentral'];
        $allowed = $kind === EclipseKind::LUNAR ? $lunarValid : $solarValid;

        foreach ($this->filters as $method) {
            if (! in_array($method, $allowed, true)) {
                throw InvalidEclipseFilterException::notAllowed($method, $kind);
            }
        }

        // a local eclipse is only total, annular or partial: other filters alone never match
        if ($this->local !== null && $this->filters !== []
            && array_intersect($this->filters, ['onlyTotal', 'onlyPartial', 'onlyAnnular']) === []) {
            throw InvalidEclipseFilterException::localNeedsType($this->filters);
        }

        if ($kind === EclipseKind::SOLAR && $this->local === null
            && $this->filters !== [] && ! $this->globalSolarFiltersCanMatch()) {
            throw InvalidEclipseFilterException::globalNeverMatches($this->filters);
        }
    }

    /**
     * swe_sol_eclipse_when_glob() (swecl.c) keeps an eclipse only when the filter holds both its
     * type and its centrality. It adds both centralities to a filter that is exactly one of
     * total / annular / hybrid, and non-central to exactly partial; a partial eclipse is always
     * non-central, a hybrid one always central. onlyCentral() / onlyNonCentral() clear each
     * other (the last one wins). Any other filter would search to the end of the ephemeris.
     */
    private function globalSolarFiltersCanMatch(): bool
    {
        $types = array_values(array_unique(array_intersect($this->filters, ['onlyTotal', 'onlyAnnular', 'onlyPartial', 'onlyHybrid'])));
        $centrality = null;
        foreach ($this->filters as $method) {
            if ($method === 'onlyCentral' || $method === 'onlyNonCentral') {
                $centrality = $method;
            }
        }

        if ($types === []) {
            return false;
        }
        if ($centrality === null) {
            return count($types) === 1;
        }

        foreach ($types as $type) {
            $matches = match ($type) {
                'onlyPartial' => $centrality === 'onlyNonCentral',
                'onlyHybrid' => $centrality === 'onlyCentral',
                default => true,
            };
            if ($matches) {
                return true;
            }
        }

        return false;
    }
}
