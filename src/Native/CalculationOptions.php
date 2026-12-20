<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native;

use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Support\Ffi\FallbackPolicy;
use InvalidArgumentException;

/**
 * The ephemeris and the corrections a calculation asks for. The defaults are apparent positions
 * (light time, aberration, deflection and nutation applied) from the Swiss Ephemeris files.
 */
final readonly class CalculationOptions
{
    public function __construct(
        public EphemerisKind $ephemeris = EphemerisKind::SWISS,
        public bool $truePositions = false,
        public bool $noNutation = false,
        public bool $j2000 = false,
        public bool $icrs = false,
        public bool $noAberration = false,
        public bool $noDeflection = false,
    ) {}

    /**
     * config swisseph.ephemeris (swiss | jpl | moshier) and swisseph.calculation.*; checks
     * swisseph.on_ephemeris_fallback too, so a wrong policy fails before the first calculation.
     */
    public static function fromConfig(): self
    {
        FallbackPolicy::fromConfig();

        $ephemeris = config('swisseph.ephemeris', EphemerisKind::SWISS->value);
        $kind = $ephemeris instanceof EphemerisKind ? $ephemeris : EphemerisKind::tryFrom((string) $ephemeris);
        if ($kind === null) {
            throw new InvalidArgumentException(sprintf(
                'Unknown swisseph.ephemeris "%s": expected %s.',
                (string) $ephemeris,
                implode(', ', array_map(static fn (EphemerisKind $k): string => $k->value, EphemerisKind::cases())),
            ));
        }

        $flag = static fn (string $key): bool => (bool) config("swisseph.calculation.{$key}", false);

        return new self(
            ephemeris: $kind,
            truePositions: $flag('true_positions'),
            noNutation: $flag('no_nutation'),
            j2000: $flag('j2000'),
            icrs: $flag('icrs'),
            noAberration: $flag('no_aberration'),
            noDeflection: $flag('no_deflection'),
        );
    }

    /** The library iflag bits of these options (no SEFLG_SPEED, observer or sidereal bits). */
    public function flags(): int
    {
        $flags = match ($this->ephemeris) {
            EphemerisKind::SWISS => Constants::SEFLG_SWIEPH,
            EphemerisKind::JPL => Constants::SEFLG_JPLEPH,
            EphemerisKind::MOSHIER => Constants::SEFLG_MOSEPH,
        };

        return $flags
            | ($this->truePositions ? Constants::SEFLG_TRUEPOS : 0)
            | ($this->noNutation ? Constants::SEFLG_NONUT : 0)
            | ($this->j2000 ? Constants::SEFLG_J2000 : 0)
            | ($this->icrs ? Constants::SEFLG_ICRS : 0)
            | ($this->noAberration ? Constants::SEFLG_NOABERR : 0)
            | ($this->noDeflection ? Constants::SEFLG_NOGDEFL : 0);
    }

    /** The ephemeris a library return flag says was used. */
    public static function ephemerisOf(int $flags): EphemerisKind
    {
        return match (true) {
            ($flags & Constants::SEFLG_JPLEPH) !== 0 => EphemerisKind::JPL,
            ($flags & Constants::SEFLG_MOSEPH) !== 0 => EphemerisKind::MOSHIER,
            default => EphemerisKind::SWISS,
        };
    }
}
