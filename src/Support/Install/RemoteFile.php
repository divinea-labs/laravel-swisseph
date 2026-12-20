<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Install;

/**
 * One downloadable file: where it goes below ephemeris_dir ($path, with the sub-folders the
 * library looks in: sat/, astNNN/) and what to verify it against. $gitSha1 is the git blob
 * SHA-1 upstream's tree lists; $size is the known byte size. Neither known → the downloader
 * checks the announced Content-Length.
 */
final readonly class RemoteFile
{
    public function __construct(
        public string $path,
        public string $url,
        public ?int $size = null,
        public ?string $gitSha1 = null,
    ) {}
}
