<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native;

use RuntimeException;

/** ext-ffi, the ffi.enable setting, or libswe.so itself is missing; the message names which. */
class FfiUnavailableException extends RuntimeException {}
