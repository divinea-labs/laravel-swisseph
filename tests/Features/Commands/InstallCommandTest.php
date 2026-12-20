<?php

declare(strict_types=1);

use DivineaLabs\Swisseph\Native\FfiUnavailableException;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Install\Downloader;
use DivineaLabs\Swisseph\Support\Install\EphemerisCatalog;
use DivineaLabs\Swisseph\Support\Install\Terminal;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Process;

const GITHUB_RAW = 'https://raw.githubusercontent.com/aloistr/swisseph/v2.10.04/ephe/';

/** The deterministic fake body of a file. */
function installFakeBody(string $path): string
{
    return "fake contents of {$path}";
}

/** A catalog manifest entry: size and git blob SHA-1 of the fake body, as upstream's tree lists them. */
function installManifestEntry(string $path): array
{
    $body = installFakeBody($path);

    return [strlen($body), sha1('blob '.strlen($body)."\0".$body)];
}

/**
 * @param  list<string>  $paths
 * @param  array<string, int>|null  $jplSizes
 */
function installFakeCatalog(array $paths, ?array $jplSizes = null): EphemerisCatalog
{
    return new EphemerisCatalog(array_combine($paths, array_map(installManifestEntry(...), $paths)), $jplSizes);
}

const DEFAULT_FILES = ['sepl_18.se1', 'semo_18.se1', 'seas_18.se1', 'sefstars.txt', 'seasnam.txt', 'seorbel.txt'];

/**
 * Serves the fake body of every GitHub raw URL, plus any other stubs.
 *
 * @param  array<string, mixed>  $others
 */
function installFakeGithub(array $others = []): void
{
    Http::fake([
        ...$others,
        GITHUB_RAW.'*' => fn (Request $request) => Http::response(installFakeBody(substr($request->url(), strlen(GITHUB_RAW)))),
    ]);
}

/** A pristine HTTP factory: forgets earlier fakes and recorded requests. */
function installFreshHttp(): void
{
    Http::swap($factory = new Factory);
    $factory->preventStrayRequests();
}

/** @return list<string> the requested URLs, in order */
function installRequestedUrls(): array
{
    $urls = [];
    Http::assertSent(function (Request $request) use (&$urls) {
        $urls[] = $request->url();

        return true;
    });

    return $urls;
}

/** @return list<string> files below $dir, relative, sorted */
function installFilesBelow(string $dir): array
{
    $files = [];
    foreach (File::allFiles($dir, true) as $file) {
        $files[] = $file->getRelativePathname();
    }
    sort($files);

    return $files;
}

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/swisseph-install-'.getmypid().'-'.bin2hex(random_bytes(4));
    config()->set('swisseph.ephemeris_dir', $this->dir);
    config()->set('swisseph.library', null);
    Http::preventStrayRequests();
    installTerminal(true);

    // swisseph:check runs at the end; it needs a library that answers without FFI.
    app()->instance(Library::class, new class extends Library
    {
        public function version(): string
        {
            return Library::PINNED_VERSION;
        }

        public function preloaded(): bool
        {
            return false;
        }
    });

    app()->instance(EphemerisCatalog::class, installFakeCatalog([
        ...DEFAULT_FILES,
        'sepl_00.se1', 'semo_00.se1', 'seas_00.se1',
        'seplm06.se1', 'semom06.se1', 'seasm06.se1',
        'sepl_24.se1', 'semo_24.se1',
        'sat/plmolist.txt', 'sat/sepm9401.se1', 'sat/sepm9402.se1',
    ]));
});

afterEach(function () {
    File::deleteDirectory($this->dir);
    // installEnvFile()'s directory, also when an assertion failed first
    if (isset($this->envDir)) {
        if (is_file($this->envDir.'/.env')) {
            chmod($this->envDir.'/.env', 0644);
        }
        File::deleteDirectory($this->envDir);
    }
});

it('downloads exactly the six default files into ephemeris_dir', function () {
    installFakeGithub();

    $this->artisan('swisseph:install --no-interaction')->assertSuccessful();

    expect(installFilesBelow($this->dir))->toEqualCanonicalizing(DEFAULT_FILES);
    expect(installRequestedUrls())->toEqualCanonicalizing(array_map(fn ($f) => GITHUB_RAW.$f, DEFAULT_FILES));
    expect(file_get_contents($this->dir.'/sepl_18.se1'))->toBe(installFakeBody('sepl_18.se1'));
});

it('downloads nothing on a second run', function () {
    installFakeGithub();
    $this->artisan('swisseph:install --no-interaction')->assertSuccessful();

    installFreshHttp();
    $this->artisan('swisseph:install --no-interaction')->assertSuccessful()->expectsOutputToContain('already present');

    Http::assertNothingSent();
});

it('re-downloads with --force and replaces a file of the wrong size', function () {
    installFakeGithub();
    $this->artisan('swisseph:install --no-interaction')->assertSuccessful();
    file_put_contents($this->dir.'/sepl_18.se1', 'truncated');

    $this->artisan('swisseph:install --no-interaction')->assertSuccessful();
    expect(file_get_contents($this->dir.'/sepl_18.se1'))->toBe(installFakeBody('sepl_18.se1'));

    installFreshHttp();
    installFakeGithub();
    $this->artisan('swisseph:install --force --no-interaction')->assertSuccessful();
    expect(installRequestedUrls())->toHaveCount(6);
});

it('adds the blocks of the requested years: BCE files carry the m infix', function () {
    installFakeGithub();

    $this->artisan('swisseph:install --from=-600 --to=599')->assertSuccessful();

    expect(installFilesBelow($this->dir))->toEqualCanonicalizing([
        'seplm06.se1', 'semom06.se1', 'seasm06.se1', 'sepl_00.se1', 'semo_00.se1', 'seas_00.se1',
        'sefstars.txt', 'seasnam.txt', 'seorbel.txt',
    ]);
});

it('skips the main-asteroid block a year has no file for, but fails for a missing planet block', function () {
    installFakeGithub();
    // sepl_24/semo_24 exist in the fake catalog, seas_24 does not
    $this->artisan('swisseph:install --from=2400 --to=2400')->assertSuccessful();
    expect($this->dir.'/sepl_24.se1')->toBeFile()->and($this->dir.'/seas_24.se1')->not->toBeFile();

    installFreshHttp();
    $this->artisan('swisseph:install --from=9000 --to=9000')->assertFailed();
    Http::assertNothingSent();
});

it('downloads every planet, Moon and asteroid block with --all', function () {
    installFakeGithub();

    $this->artisan('swisseph:install --all')->assertSuccessful();

    expect(installFilesBelow($this->dir))->toEqualCanonicalizing([
        'sepl_00.se1', 'semo_00.se1', 'seas_00.se1', 'seplm06.se1', 'semom06.se1', 'seasm06.se1',
        'sepl_18.se1', 'semo_18.se1', 'seas_18.se1', 'sepl_24.se1', 'semo_24.se1',
        'sefstars.txt', 'seasnam.txt', 'seorbel.txt',
    ]);
});

it('downloads the planetary-moon files into sat/ with --moons', function () {
    installFakeGithub();

    $this->artisan('swisseph:install --moons')->assertSuccessful();

    expect(installFilesBelow($this->dir))->toContain('sat/plmolist.txt', 'sat/sepm9401.se1', 'sat/sepm9402.se1');
});

it('fails on a body of the wrong size and leaves no file', function () {
    Http::fake([GITHUB_RAW.'*' => Http::response('same length as the real body?')]);

    $this->artisan('swisseph:install --no-interaction')->assertFailed()->expectsOutputToContain('does not match');

    expect(installFilesBelow($this->dir))->toBe([]);
});

it('fails on a body of the right size but wrong SHA-1, leaving no partial file', function () {
    $body = installFakeBody('sepl_18.se1');
    // same length as sepl_18's body, other bytes: only the SHA-1 can tell
    Http::fake([GITHUB_RAW.'sepl_18.se1' => Http::response(str_repeat('x', strlen($body))), GITHUB_RAW.'*' => fn () => Http::response('')]);

    $this->artisan('swisseph:install --no-interaction')->assertFailed()->expectsOutputToContain('checksum does not match');

    expect(installFilesBelow($this->dir))->toBe([]);
});

it('fails on an HTTP error and leaves no partial file', function () {
    Http::fake([GITHUB_RAW.'*' => Http::response('Not Found', 404)]);

    $this->artisan('swisseph:install --no-interaction')->assertFailed()->expectsOutputToContain('404');

    expect(installFilesBelow($this->dir))->toBe([]);
});

it('fetches a numbered asteroid from the asteroid archive (folder = number / 1000)', function () {
    installFakeGithub(['https://ephe.scryr.io/*' => fn () => Http::response('asteroid body', 200, ['Content-Length' => '13'])]);
    $this->artisan('swisseph:install --from=1900 --to=2000 --asteroids=136199,433')->assertSuccessful();

    // the short 1500–2099 files, named like the library looks them up
    expect(installFilesBelow($this->dir))->toContain('ast136/s136199s.se1', 'ast0/se00433s.se1');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://ephe.scryr.io/ephe/ast136/s136199s.se1');
    Http::assertSent(fn (Request $r) => $r->url() === 'https://ephe.scryr.io/ephe/ast0/se00433s.se1');
});

it('takes the long 6000-year asteroid file when the years leave 1500–2099', function () {
    installFakeGithub(['https://ephe.scryr.io/*' => Http::response('long asteroid body', 200, ['Content-Length' => '18'])]);

    $this->artisan('swisseph:install --asteroids=136199')->assertSuccessful();

    expect(installFilesBelow($this->dir))->toContain('ast136/s136199.se1');
});

it('verifies an asteroid download against the announced size', function () {
    installFakeGithub(['https://ephe.scryr.io/*' => Http::response('abc', 200, ['Content-Length' => '9999'])]);

    $this->artisan('swisseph:install --asteroids=433')->assertFailed();

    expect(installFilesBelow($this->dir))->not->toContain('ast0/se00433.se1');
    expect(glob($this->dir.'/ast0/*'))->toBe([]);
});

it('rejects --asteroids that are not positive integers, before any download', function (string $value) {
    $this->artisan("swisseph:install --asteroids={$value}")->assertFailed();

    Http::assertNothingSent();
    expect(is_dir($this->dir) ? installFilesBelow($this->dir) : [])->toBe([]);
})->with(['abc', '0', '-5', '433,,136199', '4.5', '1000000', '433;rm', '../../etc']);

it('rejects invalid --from/--to before any download', function (string $args) {
    $this->artisan("swisseph:install {$args}")->assertFailed();

    Http::assertNothingSent();
})->with(['--from=abc', '--from=2000 --to=1900', '--to=1.5', '--from=1000000']);

it('rejects an unknown --jpl value', function () {
    $this->artisan('swisseph:install --jpl=de999')->assertFailed();

    Http::assertNothingSent();
});

it('downloads de440 as de440.eph, verified by size', function () {
    Http::fake([
        'https://ssd.jpl.nasa.gov/ftp/eph/planets/Linux/de440/linux_p1550p2650.440' => Http::response('x', 200, ['Content-Length' => '1']),
        GITHUB_RAW.'*' => fn (Request $r) => Http::response(installFakeBody(substr($r->url(), strlen(GITHUB_RAW)))),
    ]);
    $catalog = installFakeCatalog(DEFAULT_FILES, ['de440' => 1, 'de441' => 1]);
    app()->instance(EphemerisCatalog::class, $catalog);

    $this->artisan('swisseph:install --jpl=de440 --no-interaction')->assertSuccessful();

    expect($this->dir.'/de440.eph')->toBeFile();
});

it('asks before the multi-gigabyte de441 and downloads nothing when declined', function () {
    installFakeGithub();
    app()->instance(EphemerisCatalog::class, installFakeCatalog(DEFAULT_FILES, ['de440' => 1, 'de441' => 1]));

    $this->artisan('swisseph:install --jpl=de441')
        ->expectsConfirmation('de441 is about 2.6 GB. Download it?', 'no')
        ->assertSuccessful();

    Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'ssd.jpl.nasa.gov'));
    expect($this->dir.'/de441.eph')->not->toBeFile();
});

it('downloads de441 after confirmation and without asking under --no-interaction', function (bool $interactive) {
    Http::fake([
        'https://ssd.jpl.nasa.gov/ftp/eph/planets/Linux/de441/linux_m13000p17000.441' => Http::response('y', 200, ['Content-Length' => '1']),
        GITHUB_RAW.'*' => fn (Request $r) => Http::response(installFakeBody(substr($r->url(), strlen(GITHUB_RAW)))),
    ]);
    app()->instance(EphemerisCatalog::class, installFakeCatalog(DEFAULT_FILES, ['de440' => 1, 'de441' => 1]));

    $command = $this->artisan('swisseph:install --jpl=de441'.($interactive ? '' : ' --no-interaction'));
    if ($interactive) {
        $command->expectsConfirmation('de441 is about 2.6 GB. Download it?', 'yes');
    }
    $command->assertSuccessful()->run();

    expect($this->dir.'/de441.eph')->toBeFile();
})->with([true, false]);

it('ends by running swisseph:check', function () {
    installFakeGithub();

    $this->artisan('swisseph:install --no-interaction')
        ->expectsOutputToContain('Swiss Ephemeris version: '.Library::PINNED_VERSION)
        ->expectsOutputToContain('sepl_18.se1: present')
        ->assertSuccessful();
});

it('still runs swisseph:check after a failed download', function () {
    // a catalog whose default files are skipped by nothing: download fails -> check sees missing files
    Http::fake([GITHUB_RAW.'*' => Http::response('', 500)]);

    $this->artisan('swisseph:install --no-interaction')->assertFailed()->expectsOutputToContain('missing');
});

it('builds the library with native/build.sh into the directory of swisseph.library', function () {
    installFakeGithub();
    Process::fake();
    config()->set('swisseph.library', $this->dir.'/lib/libswe.so');

    $this->artisan('swisseph:install --with-library --no-interaction')->assertSuccessful();

    Process::assertRan(fn ($process) => is_array($process->command)
        && str_ends_with($process->command[1], '/native/build.sh')
        && $process->command[2] === $this->dir.'/lib');
});

it('builds the library next to the ephemeris directory when swisseph.library is not set', function () {
    installFakeGithub();
    Process::fake();

    $this->artisan('swisseph:install --with-library --no-interaction')
        ->expectsOutputToContain('SWISSEPH_LIBRARY='.dirname($this->dir).'/lib/libswe.so')
        ->assertSuccessful();

    Process::assertRan(fn ($process) => $process->command[2] === dirname($this->dir).'/lib');
});

it('fails when the library build fails', function () {
    installFakeGithub();
    Process::fake(['*' => Process::result(output: '', errorOutput: 'make: cc: not found', exitCode: 2)]);

    $this->artisan('swisseph:install --with-library --no-interaction')->assertFailed()->expectsOutputToContain('build');
});

it('does not touch the library without --with-library', function () {
    installFakeGithub();
    Process::fake();

    $this->artisan('swisseph:install --no-interaction')->assertSuccessful();

    Process::assertNothingRan();
});

it('names a year outside the release instead of downloading', function () {
    $this->artisan('swisseph:install --from=-99999 --to=-99000')->assertFailed()->expectsOutputToContain('is not in the pinned release');

    Http::assertNothingSent();
});

it('fails a download whose length is unknown (no manifest size, no Content-Length)', function () {
    installFakeGithub(['https://ephe.scryr.io/*' => fn () => Http::response('maybe truncated')]);

    $this->artisan('swisseph:install --asteroids=433')->assertFailed()->expectsOutputToContain('length');

    expect(glob($this->dir.'/ast0/*'))->toBe([]);
});

it('asks for the identity encoding so Content-Length matches the stored bytes', function () {
    installFakeGithub();
    $this->artisan('swisseph:install --no-interaction')->assertSuccessful();

    Http::assertSent(fn (Request $r) => $r->header('Accept-Encoding') === ['identity']);
});

it('removes stale partial files of the target before downloading', function () {
    mkdir($this->dir);
    file_put_contents($this->dir.'/.sepl_18.se1.0123456789ab.part', 'old');
    touch($this->dir.'/.sepl_18.se1.0123456789ab.part', time() - 7200);
    file_put_contents($this->dir.'/.semo_18.se1.keep', 'other');
    installFakeGithub();

    $this->artisan('swisseph:install --no-interaction')->assertSuccessful();

    expect(installFilesBelow($this->dir))->not->toContain('.sepl_18.se1.0123456789ab.part')->toContain('.semo_18.se1.keep');
});

it('keeps a fresh partial file: it may belong to a concurrent install of the same target', function () {
    mkdir($this->dir);
    file_put_contents($this->dir.'/.sepl_18.se1.0123456789cd.part', 'in flight');
    installFakeGithub();

    $this->artisan('swisseph:install --no-interaction')->assertSuccessful();

    expect(installFilesBelow($this->dir))->toContain('.sepl_18.se1.0123456789cd.part');
});

it('leaves the stale partial of a sibling target whose name extends this one', function () {
    mkdir($this->dir);
    file_put_contents($this->dir.'/.sepl_18.se1.bak.0123456789ab.part', 'sibling');
    touch($this->dir.'/.sepl_18.se1.bak.0123456789ab.part', time() - 7200);
    installFakeGithub();

    $this->artisan('swisseph:install --no-interaction')->assertSuccessful();

    expect(installFilesBelow($this->dir))->toContain('.sepl_18.se1.bak.0123456789ab.part');
});

it('cleans stale partial files in a directory whose name has glob characters', function () {
    $this->dir .= '[ab]*';
    config()->set('swisseph.ephemeris_dir', $this->dir);
    mkdir($this->dir);
    file_put_contents($this->dir.'/.sepl_18.se1.0123456789ab.part', 'old');
    touch($this->dir.'/.sepl_18.se1.0123456789ab.part', time() - 7200);
    installFakeGithub();

    $this->artisan('swisseph:install --no-interaction')->assertSuccessful();

    expect(installFilesBelow($this->dir))->not->toContain('.sepl_18.se1.0123456789ab.part')->toContain('sepl_18.se1');
});

it('skips the library build when a download failed and says so', function () {
    Http::fake([GITHUB_RAW.'*' => Http::response('', 500)]);
    Process::fake();

    $this->artisan('swisseph:install --with-library --no-interaction')->assertFailed()->expectsOutputToContain('Skipping the library build');

    Process::assertNothingRan();
});

/** Whether stdin counts as a terminal (the test process has none: the interactive tests pretend one). */
function installTerminal(bool $tty): void
{
    app()->instance(Terminal::class, new class($tty) extends Terminal
    {
        public function __construct(private readonly bool $tty) {}

        public function stdinIsTty(): bool
        {
            return $this->tty;
        }
    });
}

/** A Library that is unusable until swisseph.library is set (as a fresh app without libswe.so). */
function installLibraryUntilConfigured(): void
{
    app()->instance(Library::class, new class extends Library
    {
        public function version(): string
        {
            if (config('swisseph.library') === null) {
                throw new FfiUnavailableException('Swiss Ephemeris is not preloaded and no library path is configured (swisseph.library).');
            }

            return Library::PINNED_VERSION;
        }

        public function preloaded(): bool
        {
            return false;
        }
    });
}

/** Points the app's .env at a temp directory; $contents null = no .env file. */
function installEnvFile(?string $contents): string
{
    $dir = test()->dir.'-env';
    File::ensureDirectoryExists($dir);
    app()->useEnvironmentPath($dir);
    $file = $dir.'/.env';
    if ($contents !== null) {
        file_put_contents($file, $contents);
    }
    test()->envDir = $dir;

    return $file;
}

const YEARS_QUESTION = 'Which years should the ephemeris files cover?';
const ASTEROIDS_QUESTION = 'Asteroids to add (comma-separated numbers, empty for none)';
const MOONS_QUESTION = 'Add the planetary-moon files (sat/, 1 MB)?';
const JPL_QUESTION = 'Add a JPL ephemeris?';
const BUILD_QUESTION = 'Build libswe.so now? (needs git, make and a C compiler)';
const ENV_QUESTION = 'Write SWISSEPH_LIBRARY to .env?';

/** The year choices as shown, sizes from the (fake, a few bytes a file) catalog. */
const YEAR_CHOICES = [
    'default' => '1800–2399 (the default, 1 MB)',
    'all' => 'Every year of the release, -13200 to 17000 (1 MB)',
    'custom' => 'Another range',
];

/** The JPL choices as shown with the real sizes. */
const JPL_CHOICES = ['none' => 'None', 'de440' => 'de440: 1550 to 2650 (98 MB)', 'de441' => 'de441: -13200 to 17191 (2.6 GB)'];

/** The JPL choices of a catalog whose JPL files are one byte. */
const JPL_CHOICES_TINY = ['none' => 'None', 'de440' => 'de440: 1550 to 2650 (1 MB)', 'de441' => 'de441: -13200 to 17191 (1 MB)'];

describe('interactive', function () {
    it('asks for the years and extras when no selection option is given, and downloads the defaults', function () {
        installFakeGithub();
        Process::fake();

        $this->artisan('swisseph:install')
            ->expectsChoice(YEARS_QUESTION, 'default', YEAR_CHOICES)
            ->expectsQuestion(ASTEROIDS_QUESTION, '')
            ->expectsConfirmation(MOONS_QUESTION, 'no')
            ->expectsChoice(JPL_QUESTION, 'none', JPL_CHOICES)
            ->assertSuccessful();

        expect(installFilesBelow($this->dir))->toEqualCanonicalizing(DEFAULT_FILES);
        Process::assertNothingRan(); // the (fake) library is usable: no build offered
    });

    it('takes a custom year range', function () {
        installFakeGithub();

        $this->artisan('swisseph:install')
            ->expectsChoice(YEARS_QUESTION, 'custom', YEAR_CHOICES)
            ->expectsQuestion('From year', '-600')
            ->expectsQuestion('To year', '599')
            ->expectsQuestion(ASTEROIDS_QUESTION, '')
            ->expectsConfirmation(MOONS_QUESTION, 'no')
            ->expectsChoice(JPL_QUESTION, 'none', JPL_CHOICES)
            ->assertSuccessful();

        expect(installFilesBelow($this->dir))->toEqualCanonicalizing([
            'seplm06.se1', 'semom06.se1', 'seasm06.se1', 'sepl_00.se1', 'semo_00.se1', 'seas_00.se1',
            'sefstars.txt', 'seasnam.txt', 'seorbel.txt',
        ]);
    });

    // Under test a rejected answer ends the command (on a terminal the prompt asks again).
    it('validates a custom year as the flags do, before any download', function (string $from, string $to, string $error) {
        $command = $this->artisan('swisseph:install')
            ->expectsChoice(YEARS_QUESTION, 'custom', YEAR_CHOICES)
            ->expectsQuestion('From year', $from);
        if ($to !== '') {
            $command->expectsQuestion('To year', $to);
        }

        $command->expectsOutputToContain($error)->assertFailed()->run();
        Http::assertNothingSent();
    })->with([
        ['abc', '', 'A year: an integer'],
        ['1000000', '', 'A year: an integer'],
        ['2000', '1900', 'Not before the first year (2000).'],
        ['1800', '1.5', 'A year: an integer'],
    ]);

    it('takes every year, asteroids, the moons and a JPL file', function () {
        Http::fake([
            'https://ssd.jpl.nasa.gov/ftp/eph/planets/Linux/de440/linux_p1550p2650.440' => Http::response('x', 200, ['Content-Length' => '1']),
            'https://ephe.scryr.io/*' => Http::response('long asteroid body', 200, ['Content-Length' => '18']),
            GITHUB_RAW.'*' => fn (Request $r) => Http::response(installFakeBody(substr($r->url(), strlen(GITHUB_RAW)))),
        ]);
        app()->instance(EphemerisCatalog::class, installFakeCatalog([
            ...DEFAULT_FILES, 'sepl_00.se1', 'semo_00.se1', 'seas_00.se1', 'sat/plmolist.txt', 'sat/sepm9401.se1',
        ], ['de440' => 1, 'de441' => 1]));

        $this->artisan('swisseph:install')
            ->expectsChoice(YEARS_QUESTION, 'all', YEAR_CHOICES)
            ->expectsQuestion(ASTEROIDS_QUESTION, '136199')
            ->expectsConfirmation(MOONS_QUESTION, 'yes')
            ->expectsChoice(JPL_QUESTION, 'de440', JPL_CHOICES_TINY)
            ->assertSuccessful();

        expect(installFilesBelow($this->dir))->toContain('sepl_00.se1', 'sat/sepm9401.se1', 'ast136/s136199.se1', 'de440.eph');
    });

    it('does not ask about de441 twice: the choice names its size', function () {
        Http::fake([
            'https://ssd.jpl.nasa.gov/ftp/eph/planets/Linux/de441/linux_m13000p17000.441' => Http::response('y', 200, ['Content-Length' => '1']),
            GITHUB_RAW.'*' => fn (Request $r) => Http::response(installFakeBody(substr($r->url(), strlen(GITHUB_RAW)))),
        ]);
        app()->instance(EphemerisCatalog::class, installFakeCatalog(DEFAULT_FILES, ['de440' => 1, 'de441' => 1]));

        $this->artisan('swisseph:install')
            ->expectsChoice(YEARS_QUESTION, 'default', YEAR_CHOICES)
            ->expectsQuestion(ASTEROIDS_QUESTION, '')
            ->expectsConfirmation(MOONS_QUESTION, 'no')
            ->expectsChoice(JPL_QUESTION, 'de441', JPL_CHOICES_TINY)
            ->doesntExpectOutputToContain('Download it?')
            ->assertSuccessful();

        expect($this->dir.'/de441.eph')->toBeFile();
    });

    it('rejects invalid asteroid numbers at the prompt', function () {
        $command = $this->artisan('swisseph:install')
            ->expectsChoice(YEARS_QUESTION, 'default', YEAR_CHOICES)
            ->expectsQuestion(ASTEROIDS_QUESTION, '433;rm');

        $command->expectsOutputToContain("got '433;rm'")->assertFailed()->run();
        Http::assertNothingSent();
    });

    it('offers the build when no library is usable, builds and writes SWISSEPH_LIBRARY into .env', function () {
        installFakeGithub();
        Process::fake();
        installLibraryUntilConfigured();
        $env = installEnvFile("APP_NAME=Laravel\nAPP_KEY=base64:abc\n");
        $lib = dirname($this->dir).'/lib/libswe.so';

        $this->artisan('swisseph:install')
            ->expectsChoice(YEARS_QUESTION, 'default', YEAR_CHOICES)
            ->expectsQuestion(ASTEROIDS_QUESTION, '')
            ->expectsConfirmation(MOONS_QUESTION, 'no')
            ->expectsChoice(JPL_QUESTION, 'none', JPL_CHOICES)
            ->expectsConfirmation(BUILD_QUESTION, 'yes')
            ->expectsConfirmation(ENV_QUESTION, 'yes')
            // the final swisseph:check sees the new path in the same run
            ->expectsOutputToContain("Library: {$lib}")
            ->expectsOutputToContain('Swiss Ephemeris version: '.Library::PINNED_VERSION)
            ->assertSuccessful();

        Process::assertRan(fn ($process) => $process->command[2] === dirname($lib));
        expect(file_get_contents($env))->toBe("APP_NAME=Laravel\nAPP_KEY=base64:abc\nSWISSEPH_LIBRARY={$lib}\n")
            ->and(config('swisseph.library'))->toBe($lib);
    });

    it('builds nothing when the build is declined', function () {
        installFakeGithub();
        Process::fake();
        installLibraryUntilConfigured();
        $env = installEnvFile("APP_NAME=Laravel\n");

        $this->artisan('swisseph:install')
            ->expectsChoice(YEARS_QUESTION, 'default', YEAR_CHOICES)
            ->expectsQuestion(ASTEROIDS_QUESTION, '')
            ->expectsConfirmation(MOONS_QUESTION, 'no')
            ->expectsChoice(JPL_QUESTION, 'none', JPL_CHOICES)
            ->expectsConfirmation(BUILD_QUESTION, 'no')
            ->expectsOutputToContain('Swiss Ephemeris unavailable')
            ->assertSuccessful(); // the downloads succeeded; the check's verdict is informational

        Process::assertNothingRan();
        expect(file_get_contents($env))->toBe("APP_NAME=Laravel\n");
    });

    it('leaves .env alone when writing is declined and prints the line instead', function () {
        installFakeGithub();
        Process::fake();
        installLibraryUntilConfigured();
        $env = installEnvFile("APP_NAME=Laravel\n");
        $lib = dirname($this->dir).'/lib/libswe.so';

        $this->artisan('swisseph:install')
            ->expectsChoice(YEARS_QUESTION, 'default', YEAR_CHOICES)
            ->expectsQuestion(ASTEROIDS_QUESTION, '')
            ->expectsConfirmation(MOONS_QUESTION, 'no')
            ->expectsChoice(JPL_QUESTION, 'none', JPL_CHOICES)
            ->expectsConfirmation(BUILD_QUESTION, 'yes')
            ->expectsConfirmation(ENV_QUESTION, 'no')
            ->expectsOutputToContain("Set SWISSEPH_LIBRARY={$lib}")
            ->assertSuccessful();

        expect(file_get_contents($env))->toBe("APP_NAME=Laravel\n")
            ->and(config('swisseph.library'))->toBeNull();
    });

    it('asks before writing .env after --with-library on an interactive terminal', function () {
        installFakeGithub();
        Process::fake();
        $env = installEnvFile("APP_NAME=Laravel\n");
        $lib = dirname($this->dir).'/lib/libswe.so';

        $this->artisan('swisseph:install --with-library')
            ->expectsConfirmation(ENV_QUESTION, 'yes')
            ->assertSuccessful();

        expect(file_get_contents($env))->toBe("APP_NAME=Laravel\nSWISSEPH_LIBRARY={$lib}\n");
    });

    it('does not offer .env when the build fails', function () {
        installFakeGithub();
        Process::fake(['*' => Process::result(output: '', errorOutput: 'make: cc: not found', exitCode: 2)]);
        $env = installEnvFile("APP_NAME=Laravel\n");

        $this->artisan('swisseph:install --with-library')->assertFailed();

        expect(file_get_contents($env))->toBe("APP_NAME=Laravel\n");
    });

    it('does not offer .env when swisseph.library already names the built file', function () {
        installFakeGithub();
        Process::fake();
        $env = installEnvFile("SWISSEPH_LIBRARY={$this->dir}/lib/libswe.so\n");
        config()->set('swisseph.library', $this->dir.'/lib/libswe.so');

        $this->artisan('swisseph:install --with-library')
            ->doesntExpectOutputToContain('Write SWISSEPH_LIBRARY')
            ->assertSuccessful();

        expect(file_get_contents($env))->toBe("SWISSEPH_LIBRARY={$this->dir}/lib/libswe.so\n");
    });
});

describe('--write-env', function () {
    it('does not write .env under --no-interaction without --write-env', function () {
        installFakeGithub();
        Process::fake();
        $env = installEnvFile("APP_NAME=Laravel\n");

        $this->artisan('swisseph:install --with-library --no-interaction')
            ->expectsOutputToContain('Set SWISSEPH_LIBRARY='.dirname($this->dir).'/lib/libswe.so')
            ->assertSuccessful();

        expect(file_get_contents($env))->toBe("APP_NAME=Laravel\n");
    });

    it('replaces every SWISSEPH_LIBRARY line and keeps the rest of .env byte for byte', function () {
        installFakeGithub();
        Process::fake();
        $before = "# comment\r\nAPP_NAME=\"My App\"\r\nSWISSEPH_LIBRARY=/old/libswe.so\r\n\r\n# SWISSEPH_LIBRARY=/commented\r\nOTHER=1\r\nexport SWISSEPH_LIBRARY = /older/libswe.so\r\nSWISSEPH_LIBRARY_X=keep";
        $env = installEnvFile($before);
        $lib = dirname($this->dir).'/lib/libswe.so';

        $this->artisan('swisseph:install --with-library --write-env --no-interaction')
            ->expectsOutputToContain("Library: {$lib}")
            ->assertSuccessful();

        // the first line takes the new value, later duplicates go (with their line ending)
        expect(file_get_contents($env))->toBe(str_replace(
            ['SWISSEPH_LIBRARY=/old/libswe.so', "export SWISSEPH_LIBRARY = /older/libswe.so\r\n"],
            ["SWISSEPH_LIBRARY={$lib}", ''],
            $before,
        ));
    });

    it('keeps the export prefix of the line it replaces', function () {
        installFakeGithub();
        Process::fake();
        $env = installEnvFile("A=1\nexport SWISSEPH_LIBRARY=/old/libswe.so\nB=2\n");
        $lib = dirname($this->dir).'/lib/libswe.so';

        $this->artisan('swisseph:install --with-library --write-env --no-interaction')->assertSuccessful();

        expect(file_get_contents($env))->toBe("A=1\nexport SWISSEPH_LIBRARY={$lib}\nB=2\n");
    });

    it('appends the line to a .env without a trailing newline', function () {
        installFakeGithub();
        Process::fake();
        $env = installEnvFile('APP_NAME=Laravel');
        $lib = dirname($this->dir).'/lib/libswe.so';

        $this->artisan('swisseph:install --with-library --write-env --no-interaction')->assertSuccessful();

        expect(file_get_contents($env))->toBe("APP_NAME=Laravel\nSWISSEPH_LIBRARY={$lib}\n");
    });

    it('quotes a path the .env parser would split', function () {
        installFakeGithub();
        Process::fake();
        config()->set('swisseph.ephemeris_dir', $this->dir.'/with space/ephe');
        $env = installEnvFile('');
        $lib = $this->dir.'/with space/lib/libswe.so';

        $this->artisan('swisseph:install --with-library --write-env --no-interaction')->assertSuccessful();

        expect(file_get_contents($env))->toBe("SWISSEPH_LIBRARY='{$lib}'\n");
        expect(Dotenv\Dotenv::parse(file_get_contents($env)))->toBe(['SWISSEPH_LIBRARY' => $lib]);
    });

    it('says the cached configuration must be rebuilt for the new value', function () {
        installFakeGithub();
        Process::fake();
        installEnvFile("APP_NAME=Laravel\n");
        app()->instance('config_loaded_from_cache', true);

        $this->artisan('swisseph:install --with-library --write-env --no-interaction')
            ->expectsOutputToContain('php artisan config:cache')
            ->assertSuccessful();
    });

    it('writes no path the .env parser cannot keep literal (a single quote): it prints the line', function () {
        installFakeGithub();
        Process::fake();
        config()->set('swisseph.ephemeris_dir', $this->dir."/it's/ephe");
        $env = installEnvFile("APP_NAME=Laravel\n");

        $this->artisan('swisseph:install --with-library --write-env --no-interaction')
            ->expectsOutputToContain('Set SWISSEPH_LIBRARY=')
            ->assertSuccessful();

        expect(file_get_contents($env))->toBe("APP_NAME=Laravel\n");
    });

    it('creates no .env when there is none: it prints the line to set', function () {
        installFakeGithub();
        Process::fake();
        $env = installEnvFile(null);
        $lib = dirname($this->dir).'/lib/libswe.so';

        $this->artisan('swisseph:install --with-library --write-env --no-interaction')
            ->expectsOutputToContain("Set SWISSEPH_LIBRARY={$lib}")
            ->assertSuccessful();

        expect($env)->not->toBeFile()
            ->and(config('swisseph.library'))->toBeNull();
    });
});

describe('without a terminal', function () {
    afterEach(function () {
        unset($_SERVER['SWISSEPH_LIBRARY'], $_ENV['SWISSEPH_LIBRARY']);
    });

    it('asks nothing when stdin is not a terminal, even without --no-interaction (CI, composer scripts, docker RUN)', function () {
        installFakeGithub();
        Process::fake();
        installTerminal(false);
        installLibraryUntilConfigured();
        $env = installEnvFile("APP_NAME=Laravel\n");

        // no expectsQuestion: any prompt fails the test
        $this->artisan('swisseph:install')->assertSuccessful();

        expect(installFilesBelow($this->dir))->toEqualCanonicalizing(DEFAULT_FILES)
            ->and(file_get_contents($env))->toBe("APP_NAME=Laravel\n");
        Process::assertNothingRan();
    });

    it('does not write .env after --with-library when stdin is not a terminal', function () {
        installFakeGithub();
        Process::fake();
        installTerminal(false);
        $env = installEnvFile("APP_NAME=Laravel\n");

        $this->artisan('swisseph:install --with-library')
            ->expectsOutputToContain('Set SWISSEPH_LIBRARY='.dirname($this->dir).'/lib/libswe.so')
            ->assertSuccessful();

        expect(file_get_contents($env))->toBe("APP_NAME=Laravel\n");
    });

    it('prints the line to set when .env cannot be written, and still runs the check', function () {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            test()->markTestSkipped('root writes a 0444 file anyway (run the suite as a regular user)');
        }
        installFakeGithub();
        Process::fake();
        $env = installEnvFile("APP_NAME=Laravel\n");
        chmod($env, 0444);
        $lib = dirname($this->dir).'/lib/libswe.so';

        $this->artisan('swisseph:install --with-library --write-env --no-interaction')
            ->expectsOutputToContain("Cannot write {$env}: set SWISSEPH_LIBRARY={$lib} yourself.")
            ->expectsOutputToContain('Swiss Ephemeris version:')
            ->assertFailed();

        expect(file_get_contents($env))->toBe("APP_NAME=Laravel\n");
    });

    it('warns when the process environment sets SWISSEPH_LIBRARY: it wins over .env', function () {
        installFakeGithub();
        Process::fake();
        // as the app's config reads it; another file name, so the build (into its directory) is a new path
        $_SERVER['SWISSEPH_LIBRARY'] = $_ENV['SWISSEPH_LIBRARY'] = '/from/the/environment/libswe-old.so';
        config()->set('swisseph.library', '/from/the/environment/libswe-old.so');
        installEnvFile("APP_NAME=Laravel\n");

        $this->artisan('swisseph:install --with-library --write-env --no-interaction')
            ->expectsOutputToContain('SWISSEPH_LIBRARY=/from/the/environment/libswe-old.so is set in the process environment and wins over .env')
            // this run does not pretend the new line works: the check uses what the next run will use
            ->expectsOutputToContain('Library: /from/the/environment/libswe-old.so')
            ->assertSuccessful();
    });

    it('warns about a process SWISSEPH_LIBRARY also when it only prints the line', function (?string $envContents) {
        installFakeGithub();
        Process::fake();
        $_SERVER['SWISSEPH_LIBRARY'] = $_ENV['SWISSEPH_LIBRARY'] = '/from/the/environment/libswe-old.so';
        config()->set('swisseph.library', '/from/the/environment/libswe-old.so');
        $env = installEnvFile($envContents);

        // no --write-env: the line is only printed, and the process variable would still win over it
        $this->artisan('swisseph:install --with-library --no-interaction')
            ->expectsOutputToContain('Set SWISSEPH_LIBRARY=')
            ->expectsOutputToContain('SWISSEPH_LIBRARY=/from/the/environment/libswe-old.so is set in the process environment and wins over .env')
            ->assertSuccessful();

        if ($envContents !== null) {
            expect(file_get_contents($env))->toBe($envContents);
        }
    })->with(['.env present' => "APP_NAME=Laravel\n", 'no .env' => null]);

    it('does not warn when SWISSEPH_LIBRARY comes from .env itself', function () {
        installFakeGithub();
        Process::fake();
        // as Dotenv loads it: the same value in the environment and in the file
        $_SERVER['SWISSEPH_LIBRARY'] = $_ENV['SWISSEPH_LIBRARY'] = '/from/dotenv/libswe-old.so';
        config()->set('swisseph.library', '/from/dotenv/libswe-old.so');
        installEnvFile("APP_NAME=Laravel\nSWISSEPH_LIBRARY=/from/dotenv/libswe-old.so\n");

        $this->artisan('swisseph:install --with-library --no-interaction')
            ->expectsOutputToContain('Set SWISSEPH_LIBRARY=')
            ->doesntExpectOutputToContain('process environment')
            ->assertSuccessful();
    });

    it('says the cached configuration must be rebuilt also when it only prints the line', function () {
        installFakeGithub();
        Process::fake();
        installEnvFile("APP_NAME=Laravel\n");
        app()->instance('config_loaded_from_cache', true);

        $this->artisan('swisseph:install --with-library --no-interaction')
            ->expectsOutputToContain('Set SWISSEPH_LIBRARY=')
            ->expectsOutputToContain('php artisan config:cache')
            ->assertSuccessful();
    });
});

it('offers the build when loading the library fails in any other way', function () {
    installFakeGithub();
    Process::fake();
    // the probe fails with something other than FfiUnavailableException; the final check then passes
    app()->instance(Library::class, new class extends Library
    {
        private bool $probed = false;

        public function version(): string
        {
            if (! $this->probed) {
                $this->probed = true;

                throw new RuntimeException('wrong ELF class');
            }

            return Library::PINNED_VERSION;
        }

        public function preloaded(): bool
        {
            return false;
        }
    });

    $this->artisan('swisseph:install')
        ->expectsChoice(YEARS_QUESTION, 'default', YEAR_CHOICES)
        ->expectsQuestion(ASTEROIDS_QUESTION, '')
        ->expectsConfirmation(MOONS_QUESTION, 'no')
        ->expectsChoice(JPL_QUESTION, 'none', JPL_CHOICES)
        ->expectsConfirmation(BUILD_QUESTION, 'no')
        ->run();

    Process::assertNothingRan();
});

it('names no flag in the asteroid prompt error', function () {
    $this->artisan('swisseph:install')
        ->expectsChoice(YEARS_QUESTION, 'default', YEAR_CHOICES)
        ->expectsQuestion(ASTEROIDS_QUESTION, 'abc')
        ->expectsOutputToContain("Asteroid numbers are positive integers up to 999999, separated by commas; got 'abc'.")
        ->assertFailed();
});

it('makes the real Library load the built path for the final check (forget)', function () {
    requireNativeLibrary();
    installFakeGithub();
    $env = installEnvFile("APP_NAME=Laravel\n");
    $libDir = $this->dir.'/lib';
    File::ensureDirectoryExists($libDir);
    copy(nativeLibraryPath(), $libDir.'/old-libswe.so');
    config()->set('swisseph.library', $libDir.'/old-libswe.so');
    app()->instance(Library::class, $library = new Library);
    $before = $library->swe();
    // the fake build.sh installs a real libswe.so where the command expects it
    Process::fake(function () use ($libDir) {
        copy(nativeLibraryPath(), $libDir.'/libswe.so');

        return Process::result();
    });

    $this->artisan('swisseph:install --with-library --write-env --no-interaction')
        ->expectsOutputToContain("Library: {$libDir}/libswe.so")
        ->expectsOutputToContain('Swiss Ephemeris version: '.Library::PINNED_VERSION)
        ->assertSuccessful();

    expect(file_get_contents($env))->toBe("APP_NAME=Laravel\nSWISSEPH_LIBRARY={$libDir}/libswe.so\n")
        ->and($library->swe())->not->toBe($before);
});

describe('downloader', function () {
    it('has no total timeout but guards stalls (a 2.6 GB file on a slow link must finish)', function () {
        $options = Downloader::transferOptions('/tmp/x');

        expect($options['timeout'])->toBe(0)
            ->and($options['connect_timeout'])->toBeGreaterThan(0)
            ->and($options['sink'])->toBe('/tmp/x')
            ->and($options['curl'][CURLOPT_LOW_SPEED_LIMIT])->toBeGreaterThan(0)
            ->and($options['curl'][CURLOPT_LOW_SPEED_TIME])->toBeGreaterThan(0);
    });

    it('guards stalls with a read timeout and no curl constants without ext-curl', function () {
        $options = Downloader::transferOptions('/tmp/x', curl: false);

        expect($options)->not->toHaveKey('curl')
            ->and($options['timeout'])->toBe(0)
            ->and($options['read_timeout'])->toBeGreaterThan(0)
            ->and($options['sink'])->toBe('/tmp/x');
    });
});

describe('bundled catalog', function () {
    it('lists the default files with a size and SHA-1 each', function () {
        $catalog = EphemerisCatalog::bundled();

        $names = array_map(fn ($f) => $f->path, $catalog->defaults());
        expect($names)->toEqualCanonicalizing(DEFAULT_FILES);
        foreach ($catalog->defaults() as $file) {
            expect($file->url)->toBe(GITHUB_RAW.$file->path)
                ->and($file->size)->toBeInt()->toBeGreaterThan(0)
                ->and($file->gitSha1)->toMatch('/^[0-9a-f]{40}$/');
        }
    });

    it('maps years to 600-year blocks', function () {
        $catalog = EphemerisCatalog::bundled();

        expect(array_map(fn ($f) => $f->path, $catalog->forYears(-600, 599)))->toEqualCanonicalizing([
            'seplm06.se1', 'semom06.se1', 'seasm06.se1', 'sepl_00.se1', 'semo_00.se1', 'seas_00.se1',
            'sefstars.txt', 'seasnam.txt', 'seorbel.txt',
        ])
            ->and(array_map(fn ($f) => $f->path, $catalog->forYears(1800, 2399)))->toEqualCanonicalizing(DEFAULT_FILES)
            ->and(array_map(fn ($f) => $f->path, $catalog->forYears(-601, -601)))->toContain('seplm12.se1');
    });

    it('names asteroid files like the library looks them up', function () {
        $catalog = EphemerisCatalog::bundled();

        expect($catalog->asteroid(433, false)->path)->toBe('ast0/se00433s.se1')
            ->and($catalog->asteroid(433, true)->path)->toBe('ast0/se00433.se1')
            ->and($catalog->asteroid(136199, false)->path)->toBe('ast136/s136199s.se1')
            ->and($catalog->asteroid(136199, false)->url)->toBe('https://ephe.scryr.io/ephe/ast136/s136199s.se1')
            ->and($catalog->asteroid(99999, false)->path)->toBe('ast99/se99999s.se1');
    });
});
