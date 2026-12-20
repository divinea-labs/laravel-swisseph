<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native;

/**
 * Whether the library computed with the ephemeris it was asked for. A missing .se1 or JPL file
 * makes it switch to a less precise ephemeris (Swiss → Moshier, JPL → Swiss) and say so only in
 * the return flags of swe_calc_ut() and friends, with a warning in serr. Functions that return
 * no flags (eclipses, rise/set, crossings, heliacal events, orbital elements) are checked with a
 * probe: one swe_calc_ut() of a body they compute, at a date they computed it. A house position
 * is checked with one swe_calc_ut() of the Sun (HousePositionService); a frame's house cusps by
 * its bodies' own calls.
 *
 * Only the ephemeris bits are compared: the flags may carry observer, coordinate and correction
 * bits, which the library also returns changed (SEFLG_SPEED, SEFLG_NONUT under sidereal…).
 *
 * One fallback leaves the flags alone: with the planet file there but the Moon file (semo_*.se1)
 * missing, the library takes the Moon from Moshier (sweph.c sweplan()), returns SEFLG_SWIEPH and
 * says so only in serr. The Earth, so every geocentric body, is computed with that Moon too: the
 * whole result counts as Moshier.
 *
 * @internal
 */
final class EphemerisCheck
{
    /** The serr text of the library's Moshier Moon substitution (sweph.c, v2.10.04). */
    public const MOSHIER_MOON = 'using Moshier eph. for moon';

    /**
     * Whether a warning tells of the Moshier Moon: its own text, or the missing Moon file
     * alone, which comes first in serr; the library leaves the text out when serr has no room
     * for it (an ephe path of 173 characters or more).
     */
    public static function isMoshierMoon(?string $warning): bool
    {
        return $warning !== null
            && (str_contains($warning, self::MOSHIER_MOON) || preg_match("/^SwissEph file 'semo_[^']*' not found/", ltrim($warning)) === 1);
    }

    /**
     * The ephemeris flag the library computed with: Moshier when it substituted the Moon, else
     * the ephemeris bits it returned.
     *
     * @param  array{flags: int, warning: ?string}  $result  a swe_calc_ut()-shaped result
     */
    public static function used(array $result): int
    {
        if (self::isMoshierMoon($result['warning'])) {
            return Constants::SEFLG_MOSEPH;
        }

        return $result['flags'] & SwissEph::EPHEMERIS_MASK;
    }

    /**
     * The fallback message of one calculation: the library's warning, else which ephemeris flag
     * it used instead of the requested one; null when it used the requested ephemeris.
     *
     * @param  array{flags: int, warning: ?string}  $result  a swe_calc_ut()-shaped result
     * @param  int  $flags  the flags the calculation was asked with
     */
    public static function fallback(array $result, int $flags): ?string
    {
        $requested = $flags & SwissEph::EPHEMERIS_MASK;
        $used = self::used($result);
        if ($used === $requested) {
            return null;
        }

        return trim((string) $result['warning']) ?: "ephemeris flag {$used} used instead of {$requested}";
    }

    /**
     * The first fallback among swe_calc_ut() of each of $bodies at each of $julianDaysUt (in
     * that order), null when there is none. Moshier needs no files: never probed. A probe the
     * library rejects is skipped: the calculation it checks has run, so the library computed
     * there with some ephemeris, which the other probes tell.
     *
     * @param  int  $flags  the flags of the probe call; only their ephemeris bits are compared
     * @param  iterable<float>  $julianDaysUt
     * @param  list<int>  $bodies  library body numbers
     */
    public static function probe(SwissEph $swe, int $flags, iterable $julianDaysUt, array $bodies): ?string
    {
        if (($flags & SwissEph::EPHEMERIS_MASK) === Constants::SEFLG_MOSEPH) {
            return null;
        }
        foreach ($julianDaysUt as $jdUt) {
            foreach ($bodies as $body) {
                try {
                    $message = self::fallback($swe->calcUt($jdUt, $body, $flags), $flags);
                } catch (SwissEphException) {
                    continue;
                }
                if ($message !== null) {
                    return $message;
                }
            }
        }

        return null;
    }
}
