<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Install;

use RuntimeException;

/** A download that failed or did not verify; nothing of it is left on disk. */
final class DownloadFailedException extends RuntimeException {}
