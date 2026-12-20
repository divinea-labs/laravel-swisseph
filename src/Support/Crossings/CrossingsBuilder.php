<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Crossings;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use DivineaLabs\Swisseph\Data\CrossingData;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Exceptions\CrossingTargetNotSetException;
use DivineaLabs\Swisseph\Exceptions\InvalidStepCountException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Events\CrossingService;
use DivineaLabs\Swisseph\Support\Calendar;
use InvalidArgumentException;

/**
 * Longitude crossings computed by the library through CrossingService: when the Sun or the Moon
 * reaches an ecliptic longitude, when the Moon crosses the ecliptic (its nodes), when a body
 * reaches a heliocentric longitude. One kind per builder: sun(), moon(), moonNode() or
 * heliocentric(); then first() or next($n) crossings after (heliocentric also before) an instant.
 */
final class CrossingsBuilder
{
    private ?CrossingKind $kind = null;

    private ?PlanetBody $body = null;

    private ?float $longitude = null;

    private ?Carbon $from = null;

    private bool $backward = false;

    private ?Sidereal $sidereal = null;

    private ?CalculationOptions $options = null;

    public function __construct(private readonly CrossingService $service) {}

    /** The Sun reaching longitude() (geocentric). */
    public function sun(): self
    {
        return $this->kind(CrossingKind::SUN, null);
    }

    /** The Moon reaching longitude() (geocentric). */
    public function moon(): self
    {
        return $this->kind(CrossingKind::MOON, null);
    }

    /** The Moon crossing the ecliptic (at its ascending or descending node); takes no longitude(). */
    public function moonNode(): self
    {
        return $this->kind(CrossingKind::MOON_NODE, null);
    }

    /** $planet reaching heliocentric longitude(): a planet, the Earth, an asteroid or a fictitious body. */
    public function heliocentric(PlanetBody $planet): self
    {
        CrossingService::assertHeliocentric($planet);

        return $this->kind(CrossingKind::HELIOCENTRIC, $planet);
    }

    /** The ecliptic longitude to reach (degrees; tropical, or sidereal with sidereal()). */
    public function longitude(float $degrees): self
    {
        if (! is_finite($degrees)) {
            throw new InvalidArgumentException('The crossing longitude must be a finite number of degrees.');
        }
        $this->longitude = $degrees;

        return $this;
    }

    /**
     * The search start: crossings after it. A string is read as UTC; a Carbon instance carries
     * its own time zone. Default: now.
     */
    public function after(CarbonInterface|string $dateTime): self
    {
        $this->from = self::utc($dateTime);
        $this->backward = false;

        return $this;
    }

    /** Heliocentric crossings before $dateTime, latest first (the library searches backwards for these only). */
    public function before(CarbonInterface|string $dateTime): self
    {
        $this->assertDirection(true, $this->kind);
        $this->from = self::utc($dateTime);
        $this->backward = true;

        return $this;
    }

    /** Longitudes in the sidereal zodiac of $mode. */
    public function sidereal(Sidereal $mode): self
    {
        $this->sidereal = $mode;

        return $this;
    }

    /** The ephemeris and corrections of the positions searched; default: CalculationOptions::fromConfig(). */
    public function options(CalculationOptions $options): self
    {
        $this->options = $options;

        return $this;
    }

    public function first(): CrossingData
    {
        return $this->next(1)[0];
    }

    /** @return list<CrossingData> $n crossings in a row, each searched from one second past the previous one */
    public function next(int $n): array
    {
        if ($n < 1) {
            throw InvalidStepCountException::mustBePositive($n);
        }
        $kind = $this->kind ?? throw CrossingTargetNotSetException::kind();
        $jdUt = Calendar::julianDay($this->from ?? Carbon::now('UTC'));

        if ($kind === CrossingKind::MOON_NODE) {
            if ($this->longitude !== null) {
                throw new InvalidArgumentException('moonNode() finds where the Moon crosses the ecliptic: it takes no longitude().');
            }

            return $this->service->moonNode($jdUt, $n, $this->sidereal, $this->options);
        }

        $longitude = $this->longitude ?? throw CrossingTargetNotSetException::longitude();

        return match ($kind) {
            CrossingKind::SUN => $this->service->sun($longitude, $jdUt, $n, $this->sidereal, $this->options),
            CrossingKind::MOON => $this->service->moon($longitude, $jdUt, $n, $this->sidereal, $this->options),
            CrossingKind::HELIOCENTRIC => $this->service->heliocentric(
                $this->body ?? throw CrossingTargetNotSetException::kind(),
                $longitude, $jdUt, $this->backward, $n, $this->sidereal, $this->options,
            ),
        };
    }

    private function kind(CrossingKind $kind, ?PlanetBody $body): self
    {
        $this->assertDirection($this->backward, $kind);
        $this->kind = $kind;
        $this->body = $body;

        return $this;
    }

    private function assertDirection(bool $backward, ?CrossingKind $kind): void
    {
        if ($backward && $kind !== null && $kind !== CrossingKind::HELIOCENTRIC) {
            throw new InvalidArgumentException('Only heliocentric crossings can be searched backwards: use after() for '.$kind->value.'() crossings, not before().');
        }
    }

    private static function utc(CarbonInterface|string $dateTime): Carbon
    {
        return is_string($dateTime)
            ? Carbon::parse($dateTime, 'UTC')
            : Carbon::instance($dateTime)->utc();
    }
}
