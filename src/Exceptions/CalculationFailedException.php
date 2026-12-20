<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Exceptions;

use RuntimeException;

/**
 * The Swiss Ephemeris could not compute what was asked: an unknown fixed star, a missing
 * asteroid or planetary moon file, and the like. The message carries the library's error text.
 */
class CalculationFailedException extends RuntimeException {}
