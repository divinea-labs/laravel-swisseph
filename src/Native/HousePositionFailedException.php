<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native;

/**
 * swe_house_pos could not place a point in the house system: Koch for a point off the ecliptic
 * that the system treats as circumpolar, Placidus near the polar circles. A frame leaves that
 * body's house position null; Swisseph::housePosition() for one point throws it.
 */
final class HousePositionFailedException extends SwissEphException {}
