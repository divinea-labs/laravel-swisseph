<?php

namespace DivineaLabs\Swisseph\Enums;

enum ObserverPosition: string
{
    /** The Earth's centre: the library default (no observer flag). */
    case GEOCENTRIC = 'geo';
    case HELIOCENTRIC = 'hel';
    case BARYCENTRIC = 'bary';
    case TOPOCENTRIC = 'topo';
    case PLANETOCENTRIC = 'pc';
}
