<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native\Events;

use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Data\OccultationContacts;
use DivineaLabs\Swisseph\Data\OccultationEventData;
use DivineaLabs\Swisseph\Data\OccultationLocation;
use DivineaLabs\Swisseph\Enums\Centrality;
use DivineaLabs\Swisseph\Enums\OccultationScope;
use DivineaLabs\Swisseph\Enums\OccultationType;
use DivineaLabs\Swisseph\Enums\OccultationVisibility;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Exceptions\UnsupportedEventBodyException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\SwissEphException;
use DivineaLabs\Swisseph\Support\Calendar;
use InvalidArgumentException;

/**
 * Occultations of a body or a fixed star by the Moon straight from the library
 * (swe_lun_occult_when_glob/_loc/_where) into OccultationEventData. An occultation of the Sun is
 * a solar eclipse.
 *
 * The searches are those of swetest -occult (v2.10.04): one conjunction per library call
 * (SE_ECL_ONE_TRY), the same steps, and the same end after 20000 lunar cycles without enough
 * events (the events found are returned). The target is a PlanetBody or a fixed star name.
 *
 * Each call is one synchronous block (see EclipseCalls); swisseph.timeout is checked before
 * each search step; an ephemeris fallback is reported once per call, after the search.
 *
 * @internal
 */
final class OccultationService
{
    use ReportsSearchFallback;

    /** swetest's SEARCH_RANGE_LUNAR_CYCLES. */
    private const MAX_LUNAR_CYCLES = 20000;

    public function __construct(private readonly Library $library) {}

    /**
     * $count occultations of $target anywhere on the Earth from $jdUt on (or back from it).
     *
     * @return list<OccultationEventData>
     */
    public function global(PlanetBody|string $target, float $jdUt, int $count, bool $backward = false, ?CalculationOptions $options = null): array
    {
        [$ipl, $star] = self::target($target);
        $calls = EclipseCalls::start($this->library, $count, $options);
        $direction = $backward ? -1 : 1;

        $events = [];
        $t = $jdUt;
        for ($cycles = 1; count($events) < $count && $cycles <= self::MAX_LUNAR_CYCLES; $cycles++) {
            $calls->tick();
            $when = $calls->swe->lunOccultWhenGlob($t, $ipl, $star, $calls->flags, C::SE_ECL_ALLTYPES_SOLAR, ($backward ? 1 : 0) | C::SE_ECL_ONE_TRY);
            $calls->check($when, 'swe_lun_occult_when_glob()');
            $flags = $when['rc'];
            $tret = $when['tret'];
            if ($flags === 0) { // none at this conjunction: try the next one
                $t = $tret[0] + $direction;

                continue;
            }

            $where = $calls->swe->lunOccultWhere($tret[0], $ipl, $star, $calls->flags);
            $calls->check($where, 'swe_lun_occult_where()');
            $attr = $where['attr'];
            // the place of maximum at sea level (*_where() leaves the altitude unset)
            [$longitude, $latitude] = [$where['geopos'][0], $where['geopos'][1]];

            $type = match (true) {
                ($flags & C::SE_ECL_PARTIAL) !== 0 => OccultationType::PARTIAL,
                ($flags & C::SE_ECL_ANNULAR_TOTAL) !== 0 => OccultationType::HYBRID,
                ($flags & C::SE_ECL_ANNULAR) !== 0 => OccultationType::ANNULAR,
                ($flags & C::SE_ECL_TOTAL) !== 0 => OccultationType::TOTAL,
                default => throw new SwissEphException("swe_lun_occult_when_glob() returned no occultation type ({$flags})."),
            };
            $central = ($flags & (C::SE_ECL_PARTIAL | C::SE_ECL_NONCENTRAL)) === 0;

            $duration = null;
            if ($central) {
                // how long the body stays covered where the maximum is, as swetest prints it
                $there = $calls->swe->lunOccultWhenLoc($tret[0] - 10, $ipl, $star, $calls->flags, [$longitude, $latitude, 0.0], 0);
                $calls->check($there, 'swe_lun_occult_when_loc()');
                if (abs($there['tret'][0] - $tret[0]) <= 2) {
                    $duration = ($there['tret'][3] - $there['tret'][2]) * 86400.0;
                }
            }

            $events[] = new OccultationEventData(
                type: $type,
                centrality: $central ? Centrality::CENTRAL : Centrality::NON_CENTRAL,
                scope: OccultationScope::GLOBAL,
                maxAt: Calendar::fromJulianDay($tret[0]),
                julianDay: $tret[0],
                deltaT: $calls->deltaT($tret[0]),
                magnitude: $attr[0],
                coreShadowKm: $attr[3],
                contacts: new OccultationContacts(
                    exteriorStart: EclipseCalls::instant($tret[2]),
                    interiorStart: EclipseCalls::instant($tret[4]),
                    interiorEnd: EclipseCalls::instant($tret[5]),
                    exteriorEnd: EclipseCalls::instant($tret[3]),
                ),
                location: new OccultationLocation(latitude: $latitude, longitude: $longitude),
                duration: $duration,
            );
            $calls->probe($tret[0], self::probeBodies($ipl));
            $t = $tret[0] + $direction;
        }
        $this->reportAfter($calls);

        return $events;
    }

    /**
     * $count occultations of $target seen from $at from $jdUt on (or back from it). The
     * visibility tells when daylight hides part of an occultation of a body other than the Sun.
     *
     * @return list<OccultationEventData>
     */
    public function local(PlanetBody|string $target, float $jdUt, GeoPosition $at, int $count, bool $backward = false, ?CalculationOptions $options = null): array
    {
        [$ipl, $star] = self::target($target);
        $calls = EclipseCalls::start($this->library, $count, $options, $at);
        $direction = $backward ? -1 : 1;
        // only the Sun is ever annular
        $types = $ipl === C::SE_SUN ? C::SE_ECL_TOTAL | C::SE_ECL_ANNULAR | C::SE_ECL_PARTIAL : C::SE_ECL_TOTAL | C::SE_ECL_PARTIAL;

        $events = [];
        $t = $jdUt;
        for ($cycles = 1; count($events) < $count && $cycles <= self::MAX_LUNAR_CYCLES; $cycles++, $t += $direction) {
            $calls->tick();
            $when = $calls->swe->lunOccultWhenLoc($t, $ipl, $star, $calls->flags, [$at->longitude, $at->latitude, $at->elevation], ($backward ? 1 : 0) | C::SE_ECL_ONE_TRY);
            $calls->check($when, 'swe_lun_occult_when_loc()');
            $flags = $when['rc'];
            $tret = $when['tret'];
            if ($flags === 0) { // not seen at this conjunction: try the next one
                $t = $tret[0] + $direction * 10;

                continue;
            }
            $t = $tret[0];

            $type = match (true) {
                ($types & $flags & C::SE_ECL_PARTIAL) !== 0 => OccultationType::PARTIAL,
                ($types & $flags & C::SE_ECL_ANNULAR) !== 0 => OccultationType::ANNULAR,
                ($types & $flags & C::SE_ECL_TOTAL) !== 0 => OccultationType::TOTAL,
                default => null,
            };
            if ($type === null) {
                continue;
            }

            $events[] = new OccultationEventData(
                type: $type,
                centrality: null,
                scope: OccultationScope::LOCAL,
                maxAt: Calendar::fromJulianDay($tret[0]),
                julianDay: $tret[0],
                deltaT: $calls->deltaT($tret[0]),
                magnitude: $when['attr'][0],
                coreShadowKm: null,
                contacts: new OccultationContacts(
                    exteriorStart: EclipseCalls::visibleInstant($flags, C::SE_ECL_1ST_VISIBLE, $tret[1]),
                    interiorStart: EclipseCalls::visibleInstant($flags, C::SE_ECL_2ND_VISIBLE, $tret[2]),
                    interiorEnd: EclipseCalls::visibleInstant($flags, C::SE_ECL_3RD_VISIBLE, $tret[3]),
                    exteriorEnd: EclipseCalls::visibleInstant($flags, C::SE_ECL_4TH_VISIBLE, $tret[4]),
                ),
                location: null,
                duration: ($tret[3] - $tret[2]) * 86400.0,
                visibility: $ipl === C::SE_SUN ? null : self::visibility($flags),
            );
            $calls->probe($tret[0], self::probeBodies($ipl));
        }
        $this->reportAfter($calls);

        return $events;
    }

    /**
     * The body number and star name of a target; rejects what the Moon cannot occult.
     *
     * @return array{0: int, 1: string}
     */
    private static function target(PlanetBody|string $target): array
    {
        if (is_string($target)) {
            if (trim($target) === '') {
                throw new InvalidArgumentException('A fixed star name must not be empty.');
            }

            return [C::SE_FIXSTAR, trim($target)];
        }

        $reason = match ($target) {
            PlanetBody::MOON => 'the Moon does not occult itself',
            PlanetBody::EARTH => 'the observer stands on the Earth',
            PlanetBody::MEAN_NODE, PlanetBody::TRUE_NODE, PlanetBody::MEAN_APOG, PlanetBody::OSCU_APOG,
            PlanetBody::INTP_APOG, PlanetBody::INTP_PERG => 'it is a point of the Moon\'s own orbit',
            PlanetBody::ECL_NUT, PlanetBody::NPLANETS => 'it is not a body',
            default => null,
        };
        if ($reason !== null) {
            throw UnsupportedEventBodyException::for($target, 'occultations', $reason);
        }

        return [$target->value, ''];
    }

    /**
     * The bodies whose ephemeris files an occultation reads: the Moon and the body (the Sun for
     * a star, which needs the Earth from the planet file).
     *
     * @return list<int>
     */
    private static function probeBodies(int $ipl): array
    {
        return [C::SE_MOON, $ipl === C::SE_FIXSTAR ? C::SE_SUN : $ipl];
    }

    /** The daylight flags of a local occultation; null when it happens at night. */
    private static function visibility(int $flags): ?OccultationVisibility
    {
        $begins = ($flags & C::SE_ECL_OCC_BEG_DAYLIGHT) !== 0;
        $ends = ($flags & C::SE_ECL_OCC_END_DAYLIGHT) !== 0;

        return match (true) {
            $begins && $ends => OccultationVisibility::DAYTIME,
            $begins => OccultationVisibility::SUNSET,
            $ends => OccultationVisibility::SUNRISE,
            default => null,
        };
    }
}
