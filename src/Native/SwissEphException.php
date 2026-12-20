<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native;

use DivineaLabs\Swisseph\Exceptions\CalculationFailedException;

/**
 * A Swiss Ephemeris function returned an error code; the message is the library's serr text.
 * Callers catch it as CalculationFailedException.
 */
class SwissEphException extends CalculationFailedException {}
