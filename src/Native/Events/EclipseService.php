<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native\Events;

use DivineaLabs\Swisseph\Data\EclipseContacts;
use DivineaLabs\Swisseph\Data\EclipseEventData;
use DivineaLabs\Swisseph\Data\EclipseLocation;
use DivineaLabs\Swisseph\Data\EclipseMagnitudes;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Data\SarosSeries;
use DivineaLabs\Swisseph\Enums\Centrality;
use DivineaLabs\Swisseph\Enums\EclipseKind;
use DivineaLabs\Swisseph\Enums\EclipseScope;
use DivineaLabs\Swisseph\Enums\EclipseType;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Constants as C;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\SwissEphException;
use DivineaLabs\Swisseph\Support\Calendar;
use InvalidArgumentException;

/**
 * Solar and lunar eclipses straight from the library (swe_sol_eclipse_when_glob/_loc/_where,
 * swe_lun_eclipse_when/_how) into EclipseEventData.
 *
 * The searches are those of swetest -solecl / -lunecl (v2.10.04): the same steps between two
 * library calls and the same type filters, so the events agree with swetest's. $types are
 * SE_ECL_* bits (0: every type); a global solar search hands them to the library, which keeps
 * an eclipse only when they hold its type and its centrality.
 *
 * Each call is one synchronous block (see EclipseCalls); swisseph.timeout is checked before
 * each search step; an ephemeris fallback is reported once per call, after the search.
 *
 * @internal
 */
final class EclipseService
{
    use ReportsSearchFallback;

    public function __construct(private readonly Library $library) {}

    /**
     * $count solar eclipses anywhere on the Earth from $jdUt on (or back from it).
     *
     * @return list<EclipseEventData>
     */
    public function solarGlobal(float $jdUt, int $count, int $types = 0, bool $backward = false, ?CalculationOptions $options = null): array
    {
        $calls = EclipseCalls::start($this->library, $count, $options);
        $types = $types & C::SE_ECL_ALLTYPES_SOLAR ?: C::SE_ECL_ALLTYPES_SOLAR;

        $events = [];
        $t = $jdUt;
        while (count($events) < $count) {
            $calls->tick();
            $when = $calls->swe->solEclipseWhenGlob($t, $calls->flags, $types, $backward ? 1 : 0);
            $calls->check($when, 'swe_sol_eclipse_when_glob()');
            $flags = $when['rc'];
            $tret = $when['tret'];
            $where = $calls->swe->solEclipseWhere($tret[0], $calls->flags);
            $calls->check($where, 'swe_sol_eclipse_where()');
            $attr = $where['attr'];
            // the place of maximum at sea level (*_where() leaves the altitude unset)
            [$longitude, $latitude] = [$where['geopos'][0], $where['geopos'][1]];

            $type = match (true) {
                ($flags & C::SE_ECL_PARTIAL) !== 0 => EclipseType::PARTIAL,
                ($flags & C::SE_ECL_ANNULAR_TOTAL) !== 0 => EclipseType::HYBRID,
                ($flags & C::SE_ECL_ANNULAR) !== 0 => EclipseType::ANNULAR,
                ($flags & C::SE_ECL_TOTAL) !== 0 => EclipseType::TOTAL,
                default => throw new SwissEphException("swe_sol_eclipse_when_glob() returned no eclipse type ({$flags})."),
            };
            $central = ($flags & (C::SE_ECL_PARTIAL | C::SE_ECL_NONCENTRAL)) === 0;

            $duration = null;
            if ($central) {
                // the duration of totality / annularity where the maximum is, as swetest prints it
                $there = $calls->swe->solEclipseWhenLoc($tret[0] - 10, $calls->flags, [$longitude, $latitude, 0.0], 0);
                $calls->check($there, 'swe_sol_eclipse_when_loc()');
                if (abs($there['tret'][0] - $tret[0]) <= 2) {
                    $duration = ($there['tret'][3] - $there['tret'][2]) * 86400.0;
                }
            }

            $events[] = new EclipseEventData(
                kind: EclipseKind::SOLAR,
                type: $type,
                scope: EclipseScope::GLOBAL,
                maxAt: Calendar::fromJulianDay($tret[0]),
                julianDay: $tret[0],
                deltaT: $calls->deltaT($tret[0]),
                magnitudes: new EclipseMagnitudes($attr[8], $attr[0], $attr[2]),
                saros: self::saros($attr),
                contacts: new EclipseContacts(
                    penumbralStart: null,
                    partialStart: EclipseCalls::instant($tret[2]),
                    centralStart: EclipseCalls::instant($tret[4]),
                    centralEnd: EclipseCalls::instant($tret[5]),
                    partialEnd: EclipseCalls::instant($tret[3]),
                    penumbralEnd: null,
                ),
                location: new EclipseLocation(latitude: $latitude, longitude: $longitude),
                coreShadowKm: $attr[3],
                duration: $duration,
                centrality: $central ? Centrality::CENTRAL : Centrality::NON_CENTRAL,
            );
            $calls->probe($tret[0], [C::SE_SUN, C::SE_MOON]);
            $t = $tret[0] + ($backward ? -1 : 1);
        }
        $this->reportAfter($calls);

        return $events;
    }

    /**
     * $count solar eclipses seen from $at from $jdUt on (or back from it). Local eclipses are
     * total, annular or partial: $types without one of these never match.
     *
     * @return list<EclipseEventData>
     */
    public function solarLocal(float $jdUt, GeoPosition $at, int $count, int $types = 0, bool $backward = false, ?CalculationOptions $options = null): array
    {
        $types = $types & C::SE_ECL_ALLTYPES_SOLAR ?: C::SE_ECL_ALLTYPES_SOLAR;
        if (($types & (C::SE_ECL_TOTAL | C::SE_ECL_ANNULAR | C::SE_ECL_PARTIAL)) === 0) {
            // the library would find eclipses forever, none of them kept: until the end of the ephemeris
            throw new InvalidArgumentException('A local solar eclipse is total, annular or partial: the types given (central, non-central or hybrid only) match none.');
        }
        $calls = EclipseCalls::start($this->library, $count, $options, $at);

        $events = [];
        $t = $jdUt;
        while (count($events) < $count) {
            $calls->tick();
            $when = $calls->swe->solEclipseWhenLoc($t, $calls->flags, [$at->longitude, $at->latitude, $at->elevation], $backward ? 1 : 0);
            $calls->check($when, 'swe_sol_eclipse_when_loc()');
            $flags = $when['rc'];
            $tret = $when['tret'];
            $attr = $when['attr'];
            $t = $tret[0] + ($backward ? -1 : 1);

            // swetest's order: a partial eclipse is reported partial even if also flagged otherwise
            $type = match (true) {
                ($types & $flags & C::SE_ECL_PARTIAL) !== 0 => EclipseType::PARTIAL,
                ($types & $flags & C::SE_ECL_ANNULAR) !== 0 => EclipseType::ANNULAR,
                ($types & $flags & C::SE_ECL_TOTAL) !== 0 => EclipseType::TOTAL,
                default => null,
            };
            if ($type === null) {
                continue;
            }

            $events[] = new EclipseEventData(
                kind: EclipseKind::SOLAR,
                type: $type,
                scope: EclipseScope::LOCAL,
                maxAt: Calendar::fromJulianDay($tret[0]),
                julianDay: $tret[0],
                deltaT: $calls->deltaT($tret[0]),
                magnitudes: new EclipseMagnitudes($attr[8], $attr[0], $attr[2]),
                saros: self::saros($attr),
                contacts: new EclipseContacts(
                    penumbralStart: null,
                    partialStart: EclipseCalls::visibleInstant($flags, C::SE_ECL_1ST_VISIBLE, $tret[1]),
                    centralStart: EclipseCalls::visibleInstant($flags, C::SE_ECL_2ND_VISIBLE, $tret[2]),
                    centralEnd: EclipseCalls::visibleInstant($flags, C::SE_ECL_3RD_VISIBLE, $tret[3]),
                    partialEnd: EclipseCalls::visibleInstant($flags, C::SE_ECL_4TH_VISIBLE, $tret[4]),
                    penumbralEnd: null,
                ),
                location: null,
                coreShadowKm: null,
                // totality or annularity (0 for a partial eclipse)
                duration: ($tret[3] - $tret[2]) * 86400.0,
            );
            $calls->probe($tret[0], [C::SE_SUN, C::SE_MOON]);
        }
        $this->reportAfter($calls);

        return $events;
    }

    /**
     * $count lunar eclipses from $jdUt on (or back from it). The place of maximum is where the
     * Moon stands in the zenith.
     *
     * @return list<EclipseEventData>
     */
    public function lunarGlobal(float $jdUt, int $count, int $types = 0, bool $backward = false, ?CalculationOptions $options = null): array
    {
        $calls = EclipseCalls::start($this->library, $count, $options);
        $types = $types & C::SE_ECL_ALLTYPES_LUNAR ?: C::SE_ECL_ALLTYPES_LUNAR;

        $events = [];
        $t = $jdUt;
        while (count($events) < $count) {
            $calls->tick();
            $when = $calls->swe->lunEclipseWhen($t, $calls->flags, $types, $backward ? 1 : 0);
            $calls->check($when, 'swe_lun_eclipse_when()');
            $flags = $when['rc'];
            $tret = $when['tret'];
            $how = $calls->swe->lunEclipseHow($tret[0], $calls->flags, [0.0, 0.0, 0.0]);
            $calls->check($how, 'swe_lun_eclipse_how()');
            $attr = $how['attr'];
            [$longitude, $latitude] = $calls->moonZenith($tret[0]);

            $type = match (true) {
                ($flags & C::SE_ECL_PARTIAL) !== 0 => EclipseType::PARTIAL,
                ($flags & C::SE_ECL_PENUMBRAL) !== 0 => EclipseType::PENUMBRAL,
                ($flags & C::SE_ECL_TOTAL) !== 0 => EclipseType::TOTAL,
                default => throw new SwissEphException("swe_lun_eclipse_when() returned no eclipse type ({$flags})."),
            };

            $events[] = new EclipseEventData(
                kind: EclipseKind::LUNAR,
                type: $type,
                scope: EclipseScope::GLOBAL,
                maxAt: Calendar::fromJulianDay($tret[0]),
                julianDay: $tret[0],
                deltaT: $calls->deltaT($tret[0]),
                magnitudes: new EclipseMagnitudes($attr[0], $attr[1]),
                saros: self::saros($attr),
                contacts: new EclipseContacts(
                    penumbralStart: EclipseCalls::instant($tret[6]),
                    partialStart: EclipseCalls::instant($tret[2]),
                    centralStart: EclipseCalls::instant($tret[4]),
                    centralEnd: EclipseCalls::instant($tret[5]),
                    partialEnd: EclipseCalls::instant($tret[3]),
                    penumbralEnd: EclipseCalls::instant($tret[7]),
                ),
                location: new EclipseLocation(latitude: $latitude, longitude: $longitude),
                coreShadowKm: null,
                duration: null,
            );
            $calls->probe($tret[0], [C::SE_SUN, C::SE_MOON]);
            $t = $tret[0] + ($backward ? -1 : 1);
        }
        $this->reportAfter($calls);

        return $events;
    }

    /** @param list<float> $attr attr[9] series, attr[10] member (truncated as swetest prints them) */
    private static function saros(array $attr): SarosSeries
    {
        return new SarosSeries((int) $attr[9], (int) $attr[10]);
    }
}
