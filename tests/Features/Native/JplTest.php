<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Enums\HouseSystems;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Facades\Swisseph as SwissephFacade;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\Positions\PositionsRequest;
use DivineaLabs\Swisseph\Native\Positions\PositionsService;
use DivineaLabs\Swisseph\Native\SwissEph;
use DivineaLabs\Swisseph\Support\Ffi\LoggedFallbacks;
use Illuminate\Support\Facades\Log;

// DE files are >= 100 MB: only the path of a missing file is tested.

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    config()->set('swisseph.jpl_file', 'de999-missing.eph');
    app()->instance(Library::class, new Library);
    (new Library)->swe()->close(); // forget the process's cached ephe path and JPL file
    LoggedFallbacks::flush();
    allowEphemerisFallback(); // every test here asks for a JPL file that does not exist
});

/** The JPL file the library was last told to use (SwissEph's per-process cache of it). */
function jplTestCurrentFile(): ?string
{
    return (new ReflectionProperty(SwissEph::class, 'currentJplFile'))->getValue();
}

function jplTestFrame(EphemerisKind $kind)
{
    return app(PositionsService::class)->frame(new PositionsRequest(
        at: Carbon::parse('2024-01-01 12:00', 'UTC'),
        bodies: PositionsRequest::defaultBodies(),
        options: new CalculationOptions($kind),
    ));
}

it('reports the ephemeris the library used when the JPL file is missing', function () {
    Log::spy();

    $frame = jplTestFrame(EphemerisKind::JPL);

    expect($frame->context->ephemeris)->toBe(EphemerisKind::SWISS);
    Log::shouldHaveReceived('warning')->once();
});

it('logs the fallback once however many frames fall back', function () {
    Log::spy();

    jplTestFrame(EphemerisKind::JPL);
    jplTestFrame(EphemerisKind::JPL);

    Log::shouldHaveReceived('warning')->once();
});

it('hands the configured jpl_file name to the library when JPL is requested', function () {
    config()->set('swisseph.jpl_file', 'de440.eph');
    Log::spy();

    jplTestFrame(EphemerisKind::JPL);

    expect(jplTestCurrentFile())->toBe('de440.eph');
});

it('does not touch the JPL file for the Swiss or Moshier ephemeris', function () {
    jplTestFrame(EphemerisKind::SWISS);
    jplTestFrame(EphemerisKind::MOSHIER);

    expect(jplTestCurrentFile())->toBeNull();
});

it('reads the JPL file name from swisseph.jpl_file, default de441.eph', function () {
    $config = require __DIR__.'/../../../config/swisseph.php';

    expect($config['jpl_file'])->toBe('de441.eph');
});

it('reads the JPL file name from SWISSEPH_JPL_FILE', function () {
    $_ENV['SWISSEPH_JPL_FILE'] = $_SERVER['SWISSEPH_JPL_FILE'] = 'de440.eph';
    try {
        $config = require __DIR__.'/../../../config/swisseph.php';
    } finally {
        unset($_ENV['SWISSEPH_JPL_FILE'], $_SERVER['SWISSEPH_JPL_FILE']);
    }

    expect($config['jpl_file'])->toBe('de440.eph');
});

it('computes with the Swiss ephemeris after a JPL request in the same process as in a fresh one', function () {
    $before = jplTestFrame(EphemerisKind::SWISS)->toArray();
    Log::spy();
    jplTestFrame(EphemerisKind::JPL);
    config()->set('swisseph.on_ephemeris_fallback', 'throw');

    $after = jplTestFrame(EphemerisKind::SWISS);

    expect($after->context->ephemeris)->toBe(EphemerisKind::SWISS)
        ->and($after->toArray())->toBe($before);
});

it('hands JPL to the library from every service', function (Closure $compute) {
    Log::spy();
    $jpl = new CalculationOptions(EphemerisKind::JPL);

    $compute($jpl);

    expect(jplTestCurrentFile())->toBe('de999-missing.eph');
    Log::shouldHaveReceived('warning')->once();
})->with([
    'positions' => [fn (CalculationOptions $o) => SwissephFacade::positions()->at('2024-01-01 12:00')->bodies(PlanetBody::SUN)->options($o)->get()],
    'house position' => [fn (CalculationOptions $o) => SwissephFacade::housePosition(100.0, 0.0, Carbon::parse('2024-01-01 12:00', 'UTC'), new GeoPosition(52.0, 21.0), HouseSystems::PLACIDUS, options: $o)],
    'risings' => [fn (CalculationOptions $o) => SwissephFacade::risings()->at('2024-01-01')->location(52.0, 21.0)->options($o)->get()],
    'meridian transits' => [fn (CalculationOptions $o) => SwissephFacade::meridianTransits()->forBody(PlanetBody::VENUS)->location(52.0, 21.0)->from('2024-01-01')->options($o)->get()],
    'eclipses' => [fn (CalculationOptions $o) => SwissephFacade::eclipses()->lunar()->from('2024-01-01')->options($o)->get()],
    'occultations' => [fn (CalculationOptions $o) => SwissephFacade::occultations()->forBody(PlanetBody::JUPITER)->from('2026-01-01')->options($o)->get()],
    'heliacal' => [fn (CalculationOptions $o) => SwissephFacade::heliacal()->forBody(PlanetBody::VENUS)->location(52.0, 21.0)->from('2024-01-01')->options($o)->get()],
    'orbital elements' => [fn (CalculationOptions $o) => SwissephFacade::orbitalElements()->forBody(PlanetBody::MARS)->from('2024-01-01')->options($o)->get()],
    'crossings' => [fn (CalculationOptions $o) => SwissephFacade::crossings()->sun()->longitude(0.0)->after('2024-01-01')->options($o)->first()],
]);

it('lists jpl_file as missing in swisseph:check when JPL is the configured ephemeris', function () {
    config()->set('swisseph.ephemeris', 'jpl');

    $this->artisan('swisseph:check')
        ->expectsOutputToContain('de999-missing.eph: missing')
        ->assertExitCode(1);
});

it('does not check the JPL file in swisseph:check for the Swiss ephemeris', function () {
    config()->set('swisseph.ephemeris', 'swiss');

    $this->artisan('swisseph:check')
        ->doesntExpectOutputToContain('de999-missing.eph')
        ->assertExitCode(0);
});
