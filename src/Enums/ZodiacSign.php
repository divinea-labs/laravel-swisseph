<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Enums;

enum ZodiacSign: string
{
    case ARIES = 'aries';
    case TAURUS = 'taurus';
    case GEMINI = 'gemini';
    case CANCER = 'cancer';
    case LEO = 'leo';
    case VIRGO = 'virgo';
    case LIBRA = 'libra';
    case SCORPIO = 'scorpio';
    case SAGITTARIUS = 'sagittarius';
    case CAPRICORN = 'capricorn';
    case AQUARIUS = 'aquarius';
    case PISCES = 'pisces';

    public static function fromLongitude(float $longitude): self
    {
        $normalized = fmod(fmod($longitude, 360.0) + 360.0, 360.0);

        return self::cases()[(int) floor($normalized / 30.0) % 12];
    }
}
