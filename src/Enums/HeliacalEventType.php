<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Enums;

enum HeliacalEventType: string
{
    case HELIACAL_RISING = 'heliacal_rising';
    case HELIACAL_SETTING = 'heliacal_setting';
    case MORNING_LAST = 'morning_last';
    case EVENING_FIRST = 'evening_first';
}
