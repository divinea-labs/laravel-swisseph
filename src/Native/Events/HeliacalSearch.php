<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native\Events;

use DivineaLabs\Swisseph\Data\HeliacalEventData;
use DivineaLabs\Swisseph\Enums\HeliacalEventType;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\SwissEph;
use DivineaLabs\Swisseph\Native\SwissEphException;
use DivineaLabs\Swisseph\Support\Calendar;
use DivineaLabs\Swisseph\Support\Ffi\Deadline;

/**
 * One HeliacalService call: the swe_heliacal_ut() arguments that stay the same from one search
 * to the next, and the start of the last event searched. The library writes its defaults into
 * the atmosphere and observer arrays; the next search gets them back, as swetest's do.
 *
 * @internal
 */
final class HeliacalSearch
{
    private const ERR = -1;

    private const TYPES = [
        C::SE_HELIACAL_RISING => HeliacalEventType::HELIACAL_RISING,
        C::SE_HELIACAL_SETTING => HeliacalEventType::HELIACAL_SETTING,
        C::SE_EVENING_FIRST => HeliacalEventType::EVENING_FIRST,
        C::SE_MORNING_LAST => HeliacalEventType::MORNING_LAST,
    ];

    private float $last = 0.0;

    /**
     * @param  array{0: float, 1: float, 2: float}  $geopos  longitude, latitude, elevation
     * @param  array<int, float>  $atmosphere  4 values
     * @param  array<int, float>  $observer  6 values
     */
    public function __construct(
        private readonly SwissEph $swe,
        private readonly string $name,
        private readonly array $geopos,
        private array $atmosphere,
        private array $observer,
        private readonly int $helflag,
        private readonly ?Deadline $deadline,
    ) {}

    /** Julian day (UT) the last search returned, found or not (0 before the first). */
    public function last(): float
    {
        return $this->last;
    }

    /** The next event of $eventType (SE_HELIACAL_RISING …) after $jdUt; a library error throws. */
    public function find(float $jdUt, int $eventType): HeliacalEventData
    {
        $this->deadline?->check();
        $r = $this->swe->heliacalUt($jdUt, $this->geopos, $this->atmosphere, $this->observer, $this->name, $eventType, $this->helflag);
        $this->last = $r['dret'][0];
        if ($r['rc'] === self::ERR) {
            $message = trim($r['error']);
            throw new SwissEphException($message !== '' ? $message : 'swe_heliacal_ut() failed.');
        }
        [$start, $optimum, $end] = $r['dret'];

        return new HeliacalEventData(
            body: $this->name,
            type: self::TYPES[$eventType],
            at: Calendar::fromJulianDay($start),
            julianDay: $start,
            optimumAt: Calendar::fromJulianDay($optimum),
            endAt: Calendar::fromJulianDay($end),
            durationMinutes: ($end - $start) * 1440.0,
        );
    }
}
