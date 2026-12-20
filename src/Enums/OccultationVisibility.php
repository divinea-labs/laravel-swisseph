<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Enums;

/**
 * Daylight at a local occultation (of a planet or star, never the Sun), from its library flags.
 * An event without a remark (null visibility) takes place entirely at night.
 */
enum OccultationVisibility: string
{
    /** Begins and ends by daylight: it cannot be observed. */
    case DAYTIME = 'daytime';

    /** Begins by daylight (SE_ECL_OCC_BEG_DAYLIGHT): only the part after sunset is observable. */
    case SUNSET = 'sunset';

    /** Ends by daylight (SE_ECL_OCC_END_DAYLIGHT): only the part before sunrise is observable. */
    case SUNRISE = 'sunrise';
}
