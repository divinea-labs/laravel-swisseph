<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native\Events;

use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Data\HeliacalEventData;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Exceptions\UnsupportedEventBodyException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\EphemerisCheck;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\SwissEph;
use DivineaLabs\Swisseph\Support\Ffi\Deadline;
use DivineaLabs\Swisseph\Support\Ffi\ReportsEphemerisFallback;
use InvalidArgumentException;

/**
 * Heliacal events straight from swe_heliacal_ut(): the visibility cycles of the Moon, the planets
 * Mercury to Neptune and fixed stars, as seen from a place.
 *
 * Each of the $count steps lists one cycle the way swetest -hev (v2.10.04) does, so the events
 * agree with swetest's: Mercury and Venus heliacal rising, morning last, evening first, heliacal
 * setting (a Mercury evening first after its next morning appearance is left out, with the rest of
 * that cycle); the Moon evening first and morning last; other planets and stars heliacal rising
 * and setting. The next step starts a day after the last event searched.
 *
 * Each call is one synchronous block: set the library state (ephe path, JPL file, topocentric
 * position), search, return Data. Only the ephemeris of the CalculationOptions is used.
 * swisseph.timeout is checked before each library call; a library error throws
 * CalculationFailedException with its message; an ephemeris fallback is reported once per call.
 *
 * @internal
 */
final class HeliacalService
{
    use ReportsEphemerisFallback;

    /** Bodies the library computes heliacal events for. */
    public const BODIES = [
        PlanetBody::MOON, PlanetBody::MERCURY, PlanetBody::VENUS, PlanetBody::MARS,
        PlanetBody::JUPITER, PlanetBody::SATURN, PlanetBody::URANUS, PlanetBody::NEPTUNE,
    ];

    public function __construct(private readonly Library $library) {}

    /** Throws when the library computes no heliacal events for $body. */
    public static function assertSupported(PlanetBody $body): void
    {
        if (! in_array($body, self::BODIES, true)) {
            throw UnsupportedEventBodyException::for($body, 'heliacal events', 'the library computes heliacal events for the Moon and Mercury to Neptune only');
        }
    }

    /**
     * $count visibility cycles of a body or a fixed star from $jdUt (UT) on.
     *
     * @param  array{0: float, 1: float, 2: float, 3: float}  $atmosphere  pressure (hPa), temperature (°C), relative humidity (%), visual range (km; 0: from the humidity)
     * @param  array{0: float, 1: float, 2: float, 3: float, 4: float, 5: float}  $observer  age (years), Snellen ratio, binocular (1/0), magnification, aperture (mm), transmission
     *                                                                                       (zeros: the library's defaults; optics apply when the magnification is set)
     * @return list<HeliacalEventData>
     */
    public function events(PlanetBody|string $target, float $jdUt, GeoPosition $at, int $count, array $atmosphere, array $observer, ?CalculationOptions $options = null): array
    {
        if ($count < 1) {
            throw new InvalidArgumentException("The number of heliacal cycles must be >= 1, got {$count}.");
        }
        if ($target instanceof PlanetBody) {
            self::assertSupported($target);
        } elseif (trim($target) === '') {
            throw new InvalidArgumentException('A fixed star name must not be empty.');
        }

        $ephemeris = ($options ?? CalculationOptions::fromConfig())->ephemeris;
        $flags = (new CalculationOptions($ephemeris))->flags();
        $swe = $this->library->swe($ephemeris); // applies the configured ephe path, and the JPL file for JPL
        $swe->setTopo($at->longitude, $at->latitude, $at->elevation);
        $search = new HeliacalSearch(
            $swe,
            $target instanceof PlanetBody ? $swe->planetName($target->value) : trim($target),
            [$at->longitude, $at->latitude, $at->elevation],
            $atmosphere,
            $observer,
            $flags | ($observer[3] > 0 ? C::SE_HELFLAG_OPTICAL_PARAMS : 0),
            Deadline::fromConfig(),
        );

        $ipl = $target instanceof PlanetBody ? $target->value : C::SE_FIXSTAR;
        $events = [];
        for ($i = 0, $t = $jdUt; $i < $count; $i++, $t = $search->last() + 1) {
            $this->cycle($search, $ipl, $t, $events);
        }

        $this->probeFallback($swe, $ipl, $flags, $events);

        return $events;
    }

    /**
     * One step of swetest's -hev loop (call_heliacal_event() without an event type).
     *
     * @param  list<HeliacalEventData>  $events
     */
    private function cycle(HeliacalSearch $search, int $ipl, float $t, array &$events): void
    {
        $first = $search->find($t, $ipl === C::SE_MOON ? C::SE_EVENING_FIRST : C::SE_HELIACAL_RISING);
        $events[] = $first;
        if ($ipl === C::SE_VENUS || $ipl === C::SE_MERCURY) {
            $events[] = $morningLast = $search->find($first->julianDay, C::SE_MORNING_LAST);
            // Mercury can appear in the evening several times without a morning appearance in
            // between: an evening first after the next heliacal rising belongs to a later cycle
            $nextRising = $ipl === C::SE_MERCURY ? $search->find($morningLast->julianDay, C::SE_HELIACAL_RISING)->julianDay : 0.0;
            $eveningFirst = $search->find($morningLast->julianDay, C::SE_EVENING_FIRST);
            if ($ipl === C::SE_MERCURY && $eveningFirst->julianDay > $nextRising) {
                return;
            }
            $events[] = $eveningFirst;
        }
        $events[] = $search->find($search->last(), $ipl === C::SE_MOON ? C::SE_MORNING_LAST : C::SE_HELIACAL_SETTING);
    }

    /**
     * swe_heliacal_ut() falls back to a less precise ephemeris without saying so. One
     * swe_calc_ut() of the Sun, the Moon and the body at each event found (until one shows a
     * fallback) tells which ephemeris the library used.
     *
     * @param  list<HeliacalEventData>  $events
     */
    private function probeFallback(SwissEph $swe, int $ipl, int $flags, array $events): void
    {
        $bodies = $ipl === C::SE_FIXSTAR ? [C::SE_SUN, C::SE_MOON] : [$ipl, C::SE_SUN, C::SE_MOON];
        $julianDays = array_map(static fn (HeliacalEventData $e): float => $e->julianDay, $events);
        $fallback = EphemerisCheck::probe($swe, $flags & SwissEph::EPHEMERIS_MASK, $julianDays, $bodies);
        if ($fallback !== null) {
            $this->reportFallback($fallback);
        }
    }
}
