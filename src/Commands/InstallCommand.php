<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Commands;

use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Install\Downloader;
use DivineaLabs\Swisseph\Support\Install\DownloadFailedException;
use DivineaLabs\Swisseph\Support\Install\EphemerisCatalog;
use DivineaLabs\Swisseph\Support\Install\RemoteFile;
use DivineaLabs\Swisseph\Support\Install\Terminal;
use Dotenv\Dotenv;
use Illuminate\Console\Command;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Process;
use InvalidArgumentException;
use Throwable;

use function Laravel\Prompts\confirm;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Downloads the Swiss Ephemeris data files into swisseph.ephemeris_dir (and, with --with-library,
 * builds libswe.so with native/build.sh), then runs swisseph:check. On an interactive terminal
 * without selection options it asks what to fetch and whether to build. After a build it writes
 * SWISSEPH_LIBRARY into an existing .env, on confirmation or with --write-env; it writes nowhere
 * else. Never run by Composer hooks: the files are AGPL-licensed data the user fetches deliberately.
 */
class InstallCommand extends Command
{
    /** @var string */
    protected $signature = 'swisseph:install
        {--from= : First year to cover (default 1800)}
        {--to= : Last year to cover (default 2399)}
        {--all : Every planet, Moon and main-asteroid file of the release (-13200 to 17000)}
        {--asteroids= : Comma-separated numbers of asteroids to fetch (e.g. 433,136199)}
        {--moons : The planetary-moon files (sat/, about 210 MB)}
        {--jpl= : A JPL ephemeris: de440 or de441 (2.6 GB)}
        {--with-library : Build libswe.so with native/build.sh (needs git, make and a C compiler)}
        {--write-env : After a build, write SWISSEPH_LIBRARY into .env without asking}
        {--force : Download again even if the file is present}';

    /** @var string */
    protected $description = 'Download the Swiss Ephemeris data files (and optionally build libswe.so) and check the setup';

    private const MAX_YEAR = 100_000;

    /** The options that select what to fetch or build: none given on a terminal = ask. */
    private const SELECTION = ['from', 'to', 'all', 'asteroids', 'moons', 'jpl', 'with-library'];

    /** The choices were made at the prompts (de441 is not confirmed a second time). */
    private bool $prompted = false;

    /** A person can answer: the input is interactive (no -n) and stdin is a real terminal. */
    private bool $terminal = false;

    public function handle(EphemerisCatalog $catalog, Downloader $downloader, Library $library, Terminal $terminal): int
    {
        // Without a TTY (CI, composer scripts, docker RUN) Symfony still reports an interactive
        // input and Prompts would answer every question with its default: behave as under -n.
        $this->terminal = $this->input->isInteractive() && $terminal->stdinIsTty();

        $dir = rtrim((string) config('swisseph.ephemeris_dir', ''), '/');
        if ($dir === '') {
            $this->error('swisseph.ephemeris_dir is not set.');

            return self::FAILURE;
        }

        if ($this->terminal && ! $this->selectionGiven()) {
            $this->askSelection($catalog, $library);
        }

        try {
            $files = $this->plan($catalog);
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }

        $status = self::SUCCESS;
        $this->line("Ephemeris dir: {$dir}");
        foreach ($files as $file) {
            if (! $this->fetch($downloader, $file, $dir)) {
                $status = self::FAILURE;
                break;
            }
        }

        if ($this->option('with-library')) {
            if ($status !== self::SUCCESS) {
                $this->warn('Skipping the library build: a download failed.');
            } elseif (($built = $this->buildLibrary($dir)) === null) {
                $status = self::FAILURE;
            } elseif (! $this->configureLibrary($built, $library)) {
                $status = self::FAILURE;
            }
        }

        // Informational: the check wants the 1800–2399 files, which a deliberate --from/--to elsewhere skips.
        $this->line('');
        $this->call('swisseph:check');

        return $status;
    }

    /**
     * Everything the options ask for, validated before anything is written.
     *
     * @return list<RemoteFile>
     */
    private function plan(EphemerisCatalog $catalog): array
    {
        $from = $this->year('from', EphemerisCatalog::DEFAULT_FROM);
        $to = $this->year('to', EphemerisCatalog::DEFAULT_TO);
        if ($from > $to) {
            throw new InvalidArgumentException("--from ({$from}) is after --to ({$to}).");
        }
        $asteroids = $this->asteroids();
        $jpl = $this->option('jpl');
        if ($jpl !== null && ! in_array($jpl, EphemerisCatalog::jplNames(), true)) {
            throw new InvalidArgumentException('--jpl must be one of: '.implode(', ', EphemerisCatalog::jplNames()).'.');
        }

        $files = $this->option('all') ? $catalog->all() : $catalog->forYears($from, $to);

        // The short asteroid files cover 1500–2099 only; a wider request needs the 6000-year ones.
        $long = $this->option('all') || $from < 1500 || $to > 2099;
        foreach ($asteroids as $number) {
            $files[] = $catalog->asteroid($number, $long);
        }
        if ($this->option('moons')) {
            array_push($files, ...$catalog->moons());
        }
        if (is_string($jpl) && $this->confirmJpl($jpl)) {
            $files[] = $catalog->jpl($jpl);
        }

        return $files;
    }

    private function year(string $option, int $default): int
    {
        $value = $this->option($option);
        if ($value === null) {
            return $default;
        }
        if (! is_string($value) || ! self::isYear($value)) {
            throw new InvalidArgumentException("--{$option} must be a year (an integer), got '{$value}'.");
        }

        return (int) $value;
    }

    private static function isYear(string $value): bool
    {
        return preg_match('/^-?\d{1,6}$/', $value) === 1 && abs((int) $value) <= self::MAX_YEAR;
    }

    /** @return list<int> */
    private function asteroids(): array
    {
        $value = $this->option('asteroids');

        try {
            return $value === null ? [] : self::asteroidNumbers((string) $value);
        } catch (InvalidArgumentException $e) {
            throw new InvalidArgumentException('--asteroids: '.$e->getMessage());
        }
    }

    /** @return list<int> */
    private static function asteroidNumbers(string $value): array
    {
        $numbers = [];
        foreach (explode(',', $value) as $part) {
            if (preg_match('/^[1-9]\d{0,5}$/', trim($part)) !== 1) {
                throw new InvalidArgumentException("Asteroid numbers are positive integers up to 999999, separated by commas; got '{$part}'.");
            }
            $numbers[(int) trim($part)] = (int) trim($part);
        }

        return array_values($numbers);
    }

    private function confirmJpl(string $name): bool
    {
        if ($name !== 'de441' || ! $this->terminal || $this->prompted) {
            return true;
        }
        if ($this->confirm('de441 is about 2.6 GB. Download it?', false)) {
            return true;
        }
        $this->comment('Skipping de441.');

        return false;
    }

    private function fetch(Downloader $downloader, RemoteFile $file, string $dir): bool
    {
        $target = "{$dir}/{$file->path}";
        if (! $this->option('force') && $this->present($file, $target)) {
            $this->line("  {$file->path}: already present");

            return true;
        }

        try {
            $downloader->download($file, $dir);
        } catch (DownloadFailedException $e) {
            $this->error('  '.$e->getMessage());

            return false;
        }
        $this->info("  {$file->path}: downloaded");

        if (str_starts_with($file->path, 'de4') && config('swisseph.jpl_file') !== $file->path) {
            $this->comment("  To use it: SWISSEPH_EPHEMERIS=jpl SWISSEPH_JPL_FILE={$file->path}");
        }

        return true;
    }

    /**
     * Present = there and, where the size is known, of that size (a wrong size is replaced).
     * Sizes only: an existing file is not re-hashed (use --force to verify by downloading again).
     */
    private function present(RemoteFile $file, string $target): bool
    {
        if (! is_file($target)) {
            return false;
        }
        clearstatcache(true, $target);

        return $file->size !== null ? filesize($target) === $file->size : filesize($target) > 0;
    }

    /** The path of the built libswe.so, or null when the build failed. */
    private function buildLibrary(string $epheDir): ?string
    {
        $configured = config('swisseph.library');
        $libDir = is_string($configured) && $configured !== '' ? dirname($configured) : dirname($epheDir).'/lib';
        $script = dirname(__DIR__, 2).'/native/build.sh';

        $this->line("Building libswe.so into {$libDir} (native/build.sh) …");
        $result = Process::forever()->run(['bash', $script, $libDir], function (string $type, string $output): void {
            $this->output->write($output);
        });
        if (! $result->successful()) {
            $this->error('The library build failed (exit '.$result->exitCode().'): needs git, make and a C compiler. '.trim($result->errorOutput()));

            return null;
        }
        $this->info("Library built: {$libDir}/libswe.so");

        return "{$libDir}/libswe.so";
    }

    private function selectionGiven(): bool
    {
        foreach (self::SELECTION as $option) {
            $value = $this->option($option);
            if ($value !== null && $value !== false) {
                return true;
            }
        }

        return false;
    }

    /** Asks for what the selection options would say and stores the answers as those options. */
    private function askSelection(EphemerisCatalog $catalog, Library $library): void
    {
        $this->prompted = true;

        $years = select(
            label: 'Which years should the ephemeris files cover?',
            options: [
                'default' => EphemerisCatalog::DEFAULT_FROM.'–'.EphemerisCatalog::DEFAULT_TO.' (the default, '
                    .self::size($catalog->forYears(EphemerisCatalog::DEFAULT_FROM, EphemerisCatalog::DEFAULT_TO)).')',
                'all' => 'Every year of the release, -13200 to 17000 ('.self::size($catalog->all()).')',
                'custom' => 'Another range',
            ],
            default: 'default',
        );
        if ($years === 'all') {
            $this->input->setOption('all', true);
        } elseif ($years === 'custom') {
            $from = text(label: 'From year', default: (string) EphemerisCatalog::DEFAULT_FROM, validate: fn (string $value) => self::isYear($value)
                ? null : 'A year: an integer up to '.self::MAX_YEAR.' either side of 0.');
            $to = text(label: 'To year', default: (string) EphemerisCatalog::DEFAULT_TO, validate: fn (string $value) => match (true) {
                ! self::isYear($value) => 'A year: an integer up to '.self::MAX_YEAR.' either side of 0.',
                (int) $value < (int) $from => "Not before the first year ({$from}).",
                default => null,
            });
            $this->input->setOption('from', $from);
            $this->input->setOption('to', $to);
        }

        $asteroids = trim(text(
            label: 'Asteroids to add (comma-separated numbers, empty for none)',
            placeholder: 'e.g. 433,136199',
            validate: function (string $value): ?string {
                try {
                    trim($value) === '' || self::asteroidNumbers($value);
                } catch (InvalidArgumentException $e) {
                    return $e->getMessage();
                }

                return null;
            },
        ));
        if ($asteroids !== '') {
            $this->input->setOption('asteroids', $asteroids);
        }

        $this->input->setOption('moons', confirm('Add the planetary-moon files (sat/, '.self::size($catalog->moons()).')?', default: false));

        $jpl = select(
            label: 'Add a JPL ephemeris?',
            options: [
                'none' => 'None',
                'de440' => 'de440: 1550 to 2650 ('.self::size([$catalog->jpl('de440')]).')',
                'de441' => 'de441: -13200 to 17191 ('.self::size([$catalog->jpl('de441')]).')',
            ],
            default: 'none',
        );
        if ($jpl !== 'none') {
            $this->input->setOption('jpl', $jpl);
        }

        if (! $this->libraryUsable($library)
            && confirm('Build libswe.so now? (needs git, make and a C compiler)', default: true)) {
            $this->input->setOption('with-library', true);
        }
    }

    /**
     * What swisseph:check decides with: the configured or preloaded library answers. Any failure
     * counts (a missing file, a wrong .so, a broken FFI setup): the final check reports which.
     */
    private function libraryUsable(Library $library): bool
    {
        try {
            $library->version();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * The download size, in binary units (de441: 2.6 GB), at least 1 MB.
     *
     * @param  list<RemoteFile>  $files
     */
    private static function size(array $files): string
    {
        $bytes = array_sum(array_map(fn (RemoteFile $file) => $file->size ?? 0, $files));

        return $bytes >= 1024 ** 3 ? round($bytes / 1024 ** 3, 1).' GB' : max(1, (int) round($bytes / 1024 ** 2)).' MB';
    }

    /**
     * Points swisseph.library at the built library: in .env (after confirmation, or with
     * --write-env) and in this run's configuration, so the final swisseph:check loads it.
     * False only when writing .env failed (the line to set is printed instead).
     */
    private function configureLibrary(string $path, Library $library): bool
    {
        if (config('swisseph.library') === $path) {
            return true;
        }
        if ($this->laravel->configurationIsCached()) {
            $this->warn('The configuration is cached: after setting SWISSEPH_LIBRARY run php artisan config:cache (or config:clear).');
        }

        $env = $this->laravel->environmentFilePath();
        $line = self::envLine($path);
        // A variable of the process environment wins over .env (immutable repository): whatever
        // this run writes or prints, the next run would not see it, and this run must not pretend.
        $fromProcess = self::processLibrary($env);
        if ($fromProcess !== null && $fromProcess !== $path) {
            $this->warn("SWISSEPH_LIBRARY={$fromProcess} is set in the process environment and wins over .env: "
                .'change or unset it there.');
        }
        if (str_contains($path, "'") || str_contains($path, "\n")) {
            // No .env quoting keeps such a path literal; the user writes it by hand.
            $this->line("Set {$line}");

            return true;
        }
        if (! is_file($env)) {
            // Not created: an app without .env is configured through its real environment
            // (server, container, CI), where a one-line .env would be a second, easily missed source.
            $this->line("Set {$line} in the app's environment (there is no {$env} to write it to).");

            return true;
        }
        $write = $this->option('write-env')
            || ($this->terminal && confirm('Write SWISSEPH_LIBRARY to .env?', default: true, hint: "{$line} into {$env}"));
        if (! $write) {
            $this->line("Set {$line}");

            return true;
        }

        // Checked first and silenced: Laravel turns the warning of a failed read or write into an exception.
        $contents = is_readable($env) && is_writable($env) ? @file_get_contents($env) : false;
        $written = $contents !== false && @file_put_contents($env, self::withLibraryLine($contents, $line), LOCK_EX) !== false;
        if (! $written) {
            $this->error("Cannot write {$env}: set {$line} yourself.");

            return false;
        }
        $this->info("Wrote {$line} to {$env}.");
        if ($fromProcess !== null && $fromProcess !== $path) {
            return true;
        }

        config()->set('swisseph.library', $path);
        $library->forget();

        return true;
    }

    /** SWISSEPH_LIBRARY when the process environment sets it (not Dotenv loading it from .env). */
    private static function processLibrary(string $env): ?string
    {
        $value = Env::get('SWISSEPH_LIBRARY');
        if (! is_string($value)) {
            return null;
        }
        $contents = is_file($env) && is_readable($env) ? @file_get_contents($env) : false;
        $fromFile = $contents === false ? null : (Dotenv::parse($contents)['SWISSEPH_LIBRARY'] ?? null);

        return $value === $fromFile ? null : $value;
    }

    /**
     * .env with the line: the first SWISSEPH_LIBRARY line takes it (keeping an `export ` prefix),
     * later duplicates are removed with their line ending; without one it is appended.
     */
    private static function withLibraryLine(string $contents, string $line): string
    {
        $pattern = '/^[ \t]*(export[ \t]+)?SWISSEPH_LIBRARY[ \t]*=[^\r\n]*(\r?\n)?/m';
        if (preg_match($pattern, $contents) === 1) {
            $first = true;

            return (string) preg_replace_callback($pattern, function (array $match) use ($line, &$first): string {
                if (! $first) {
                    return '';
                }
                $first = false;

                return (($match[1] ?? '') !== '' ? 'export ' : '').$line.($match[2] ?? '');
            }, $contents);
        }
        $eol = str_contains($contents, "\r\n") ? "\r\n" : "\n";

        return $contents.($contents === '' || str_ends_with($contents, "\n") ? '' : $eol).$line.$eol;
    }

    /** SWISSEPH_LIBRARY=<path>, single-quoted (literal for the .env parser) when the path needs it. */
    private static function envLine(string $path): string
    {
        return 'SWISSEPH_LIBRARY='.(preg_match('#^[A-Za-z0-9_./+-]+$#', $path) === 1 ? $path : "'{$path}'");
    }
}
