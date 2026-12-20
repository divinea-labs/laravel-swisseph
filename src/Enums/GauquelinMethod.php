<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Enums;

/** How swe_gauquelin_sector places a body in the 36 Gauquelin sectors (Section::GAUQUELIN). */
enum GauquelinMethod: int
{
    /** Geometrically, from the ecliptic longitude and latitude. */
    case WITH_LATITUDE = 0;

    /** Geometrically, from the ecliptic longitude with the latitude set to 0. */
    case WITHOUT_LATITUDE = 1;

    /** From the times of rise and set of the disc centre, without refraction. */
    case RISE_SET_DISC_CENTER = 2;

    /** From the times of rise and set of the disc centre, with refraction. */
    case RISE_SET_DISC_CENTER_REFRACTED = 3;

    /** From the times of rise and set of the upper limb, without refraction. */
    case RISE_SET_UPPER_LIMB = 4;

    /** From the times of rise and set of the upper limb, with refraction. */
    case RISE_SET_UPPER_LIMB_REFRACTED = 5;
}
