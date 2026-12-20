<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Support\Install;

use InvalidArgumentException;

/**
 * Which files cover which years, and where they come from (spec §8):
 *
 *  - the `aloistr/swisseph` repository at the pinned tag: planets (sepl), Moon (semo) and main
 *    asteroids (seas) in 600-year blocks, `sefstars.txt`, `seasnam.txt`, `seorbel.txt`, the
 *    planetary moons (`sat/`). Upstream ships no md5sum.txt at the tag, so the bundled manifest
 *    (resources/ephemeris-manifest.json: size and git blob SHA-1 of every file, read from the tag's
 *    git tree) is the checksum source;
 *  - ephe.scryr.io/ephe (the asteroid archive Astrodienst's download page points to) for numbered
 *    asteroids, in folders of 1000: `astN/`; no checksums, so size = Content-Length;
 *  - NASA JPL SSD for DE440 / DE441 (known sizes).
 *
 * File names: block b = floor(year / 600) starts at 600·b; the number in the name is |start| / 100,
 * with an `m` infix before it for BCE blocks (`sepl_18` = 1800–2399, `seplm06` = 600 BCE–1 BCE).
 */
final class EphemerisCatalog
{
    public const TAG = 'v2.10.04';

    private const GITHUB_RAW = 'https://raw.githubusercontent.com/aloistr/swisseph/'.self::TAG.'/ephe/';

    private const ASTEROID_ARCHIVE = 'https://ephe.scryr.io/ephe/';

    private const JPL_BASE = 'https://ssd.jpl.nasa.gov/ftp/eph/planets/Linux/';

    /** The files every installation needs next to the blocks (fixed stars, asteroid names, orbital elements). */
    private const SUPPORT = ['sefstars.txt', 'seasnam.txt', 'seorbel.txt'];

    /** DE name => [source file name at JPL, bytes] */
    private const JPL = [
        'de440' => ['de440/linux_p1550p2650.440', 102_272_352],
        'de441' => ['de441/linux_m13000p17000.441', 2_788_676_624],
    ];

    /** The default years: sepl_18, semo_18, seas_18. */
    public const DEFAULT_FROM = 1800;

    public const DEFAULT_TO = 2399;

    /**
     * @param  array<string, array{0: int, 1: string}>  $files  path below ephe/ => [size, git blob SHA-1]
     * @param  array<string, int>|null  $jplSizes  byte sizes of the JPL files (tests shrink them)
     */
    public function __construct(
        private readonly array $files,
        private readonly ?array $jplSizes = null,
    ) {}

    public static function bundled(): self
    {
        $manifest = json_decode((string) file_get_contents(dirname(__DIR__, 3).'/resources/ephemeris-manifest.json'), true, flags: JSON_THROW_ON_ERROR);

        return new self($manifest['files']);
    }

    /** @return list<RemoteFile> */
    public function defaults(): array
    {
        return $this->forYears(self::DEFAULT_FROM, self::DEFAULT_TO);
    }

    /**
     * The blocks covering [$from, $to] plus the support files. A block without a planet or Moon
     * file is out of the library's range (error); the asteroid set covers fewer years and is skipped.
     *
     * @return list<RemoteFile>
     */
    public function forYears(int $from, int $to): array
    {
        $files = [];
        for ($block = (int) floor($from / 600); $block <= (int) floor($to / 600); $block++) {
            $number = str_pad((string) (abs($block) * 6), 2, '0', STR_PAD_LEFT);
            foreach (['sepl', 'semo', 'seas'] as $family) {
                $name = $family.($block < 0 ? 'm' : '_').$number.'.se1';
                if (isset($this->files[$name])) {
                    $files[] = $this->file($name);
                } elseif ($family !== 'seas') {
                    throw new InvalidArgumentException("No {$family} ephemeris file covers the years {$from}..{$to} ({$name} is not in the pinned release).");
                }
            }
        }

        return [...$files, ...$this->support()];
    }

    /** @return list<RemoteFile> every planet, Moon and main-asteroid block plus the support files */
    public function all(): array
    {
        $files = [];
        foreach (array_keys($this->files) as $name) {
            if (preg_match('/^se(pl|mo|as)m?_?\d+\.se1$/', $name) === 1) {
                $files[] = $this->file($name);
            }
        }

        return [...$files, ...$this->support()];
    }

    /** @return list<RemoteFile> the planetary-moon files (sat/) */
    public function moons(): array
    {
        $files = [];
        foreach (array_keys($this->files) as $name) {
            if (str_starts_with($name, 'sat/')) {
                $files[] = $this->file($name);
            }
        }

        return $files;
    }

    /**
     * A numbered asteroid: the short file (1500–2099) or the long one (3000 BCE–3000 CE), in the
     * folder and under the name the library looks for (`ast136/s136199s.se1`, `ast0/se00433.se1`).
     */
    public function asteroid(int $number, bool $long): RemoteFile
    {
        if ($number < 1 || $number > 999_999) {
            throw new InvalidArgumentException("Asteroid number {$number} is outside 1..999999.");
        }
        $stem = $number > 99_999 ? 's'.$number : 'se'.str_pad((string) $number, 5, '0', STR_PAD_LEFT);
        $path = 'ast'.intdiv($number, 1000).'/'.$stem.($long ? '' : 's').'.se1';

        return new RemoteFile($path, self::ASTEROID_ARCHIVE.$path);
    }

    /** @return list<string> */
    public static function jplNames(): array
    {
        return array_keys(self::JPL);
    }

    /** A JPL DE file, stored as `deNNN.eph` (the name swisseph.jpl_file defaults to). */
    public function jpl(string $name): RemoteFile
    {
        if (! isset(self::JPL[$name])) {
            throw new InvalidArgumentException("Unknown JPL ephemeris {$name}; use ".implode(' or ', self::jplNames()).'.');
        }
        [$source, $size] = self::JPL[$name];

        return new RemoteFile($name.'.eph', self::JPL_BASE.$source, $this->jplSizes[$name] ?? $size);
    }

    /** @return list<RemoteFile> */
    private function support(): array
    {
        return array_map($this->file(...), self::SUPPORT);
    }

    private function file(string $name): RemoteFile
    {
        if (! isset($this->files[$name])) {
            throw new InvalidArgumentException("{$name} is not in the pinned release.");
        }

        return new RemoteFile($name, self::GITHUB_RAW.$name, $this->files[$name][0], $this->files[$name][1]);
    }
}
