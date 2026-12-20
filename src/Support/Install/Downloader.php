<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Install;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Downloads one RemoteFile below a base directory: streamed (sink) to a temp file next to its
 * destination, verified, then renamed into place, so the destination either holds the complete
 * verified file or does not exist. A failed or mismatching download removes its temp file; one left
 * by a killed process is removed by the next install of that target once it is an hour old.
 */
final class Downloader
{
    private const STALE_AFTER_SECONDS = 3600;

    public function download(RemoteFile $file, string $baseDir): void
    {
        $target = rtrim($baseDir, '/').'/'.$file->path;
        $dir = dirname($target);
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new DownloadFailedException("Cannot create {$dir}.");
        }

        $this->removeStalePartials($dir, basename($target));

        $temp = $dir.'/.'.basename($target).'.'.bin2hex(random_bytes(6)).'.part';
        try {
            try {
                $response = Http::withOptions(self::transferOptions($temp))
                    // identity: Content-Length must describe the bytes stored, not a compressed form
                    ->withHeaders(['Accept-Encoding' => 'identity'])
                    ->get($file->url);
            } catch (ConnectionException $e) {
                throw new DownloadFailedException("{$file->path}: {$e->getMessage()}", 0, $e);
            }

            if (! $response->successful()) {
                throw new DownloadFailedException("{$file->path}: HTTP {$response->status()} from {$file->url}.");
            }

            $this->verify($file, $temp, $response->header('Content-Length'));

            if (! rename($temp, $target)) {
                throw new DownloadFailedException("Cannot move the download into {$target}.");
            }
        } finally {
            if (is_file($temp)) {
                unlink($temp);
            }
        }
    }

    /**
     * Leftovers of a run that was killed before its cleanup. Only files untouched for an hour: a
     * download in flight (a concurrent install of the same target, which has its own unique temp
     * name) keeps writing, so it is never mistaken for a leftover. Names are matched literally.
     */
    private function removeStalePartials(string $dir, string $name): void
    {
        $pattern = '/^'.preg_quote(".{$name}.", '/').'[0-9a-f]{12}\.part$/';
        foreach (scandir($dir) ?: [] as $entry) {
            if (preg_match($pattern, $entry) !== 1) {
                continue;
            }
            $path = "{$dir}/{$entry}";
            $modified = @filemtime($path);
            if ($modified !== false && $modified < time() - self::STALE_AFTER_SECONDS) {
                @unlink($path);
            }
        }
    }

    /**
     * Guzzle options of one transfer. No total timeout (a 2.6 GB file must be able to finish on a
     * slow link); a stalled transfer is aborted instead: by curl under 1 KB/s for 60 s, or, without
     * ext-curl (Guzzle's stream handler), after 60 s without a byte.
     *
     * @param  ?bool  $curl  whether ext-curl handles the transfer; null: whether it is loaded
     * @return array<string, mixed>
     */
    public static function transferOptions(string $sink, ?bool $curl = null): array
    {
        $options = ['sink' => $sink, 'connect_timeout' => 30, 'timeout' => 0];

        return ($curl ?? extension_loaded('curl'))
            ? $options + ['curl' => [CURLOPT_LOW_SPEED_LIMIT => 1024, CURLOPT_LOW_SPEED_TIME => 60]]
            : $options + ['read_timeout' => 60];
    }

    private function verify(RemoteFile $file, string $temp, string $announced): void
    {
        clearstatcache(true, $temp);
        $actual = is_file($temp) ? (int) filesize($temp) : 0;

        $expected = $file->size ?? ($announced !== '' ? (int) $announced : null);
        if ($expected === null) {
            // Nothing to tell a complete file from a truncated one: refuse it.
            throw new DownloadFailedException("{$file->path}: the length of the download is unknown (no known size, no Content-Length); not keeping it.");
        }
        if ($actual === 0 || $actual !== $expected) {
            throw new DownloadFailedException("{$file->path}: size {$actual} bytes does not match the expected {$expected}.");
        }

        if ($file->gitSha1 !== null) {
            // The checksum git (and so upstream's tree) lists: SHA-1 of "blob <size>\0<bytes>".
            $context = hash_init('sha1');
            hash_update($context, "blob {$actual}\0");
            hash_update_file($context, $temp);
            if (! hash_equals($file->gitSha1, hash_final($context))) {
                throw new DownloadFailedException("{$file->path}: checksum does not match the pinned release.");
            }
        }
    }
}
