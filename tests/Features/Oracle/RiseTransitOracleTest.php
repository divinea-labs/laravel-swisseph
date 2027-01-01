<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\DiscMode;
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Events\RiseTransitService;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Calendar;
use DivineaLabs\Swisseph\Tests\Support\SwetestOracle;

/*
 * RiseTransitService against swetest -rise / -metr (same pin): every case of the 0.x parity
 * datasets (FfiRiseTransitParityTest, deleted) whose options still mean something; swetest
 * ignores -s, -bwd, -obs and -opt for these events, so those cases went. Times agree within
 * 0.1 s (swetest prints tenths of a second).
 */

beforeEach(function () {
    requireNativeLibrary();
    if (! is_file(nativeSwetestPath())) {
        $this->markTestSkipped('swetest not found at '.nativeSwetestPath().' (run native/build.sh --with-swetest)');
    }
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

/** Seconds between two instants (null when exactly one of them is null). */
function riseOracleGap(?Carbon $a, ?Carbon $b): ?float
{
    if ($a === null || $b === null) {
        return $a === $b ? 0.0 : null;
    }

    return SwetestOracle::secondsBetween($a, $b);
}

/**
 * @param  list<array<string, ?float>>  $actual  Julian days (UT)
 * @param  list<array<string, ?Carbon>>  $expected
 */
function expectOracleTimes(array $actual, array $expected): void
{
    expect($actual)->toHaveCount(count($expected));
    foreach ($expected as $i => $pair) {
        foreach ($pair as $key => $time) {
            $value = $actual[$i][$key];
            $gap = riseOracleGap($value === null ? null : Calendar::fromJulianDay($value), $time);
            expect($gap)->not->toBeNull("pair {$i} {$key}: ".var_export($value, true).' vs '.($time?->format('Y-m-d H:i:s.u') ?? 'none'))
                ->and($gap)->toBeLessThanOrEqual(0.1, "pair {$i} {$key}");
        }
    }
}

/** @return list<PlanetBody> every body swetest can select for an event and the library can rise */
function riseOracleBodies(): array
{
    $excluded = [PlanetBody::EARTH, PlanetBody::ECL_NUT, PlanetBody::NPLANETS, PlanetBody::INTP_APOG,
        PlanetBody::PROSERPINA]; // swetest has no letter for it; PositionsOracleTest compares its position

    return array_values(array_filter(PlanetBody::cases(), fn (PlanetBody $b) => ! in_array($b, $excluded, true)));
}

final class RiseCase
{
    public function __construct(
        public PlanetBody|string $body = PlanetBody::SUN,
        public string $start = '2026-12-19 00:00:00',
        public float $latitude = 52.2297,
        public float $longitude = 21.0122,
        public float $elevation = 100.0,
        public int $days = 3,
        public DiscMode $disc = DiscMode::BOTTOM,
        public bool $refraction = true,
        public float $pressure = 1013.25,
        public float $temperature = 15.0,
        public EphemerisKind $ephemeris = EphemerisKind::SWISS,
    ) {}

    public function at(): Carbon
    {
        return Carbon::parse($this->start, 'UTC');
    }

    /** @return list<string> */
    public function swetestArgs(bool $rise = true): array
    {
        $args = [
            is_string($this->body) ? 'pf' : SwetestOracle::bodyArgument($this->body),
            ...(is_string($this->body) ? ['xf'.$this->body] : []),
            "geopos{$this->longitude},{$this->latitude},{$this->elevation}",
            'b'.SwetestOracle::dateArgument($this->at()),
            'ut'.$this->at()->format('H:i:s'),
            "n{$this->days}",
        ];
        if ($rise) {
            $args[] = $this->disc->value;
            if (! $this->refraction) {
                $args[] = 'norefrac';
            }
            $args[] = "at{$this->pressure},{$this->temperature},40,0";
        }

        return [...$args, ...match ($this->ephemeris) {
            EphemerisKind::SWISS => [],
            EphemerisKind::MOSHIER => ['emos'],
            EphemerisKind::JPL => ['ejpl'],
        }];
    }

    public function geo(): GeoPosition
    {
        return new GeoPosition($this->latitude, $this->longitude, $this->elevation);
    }

    public function options(): CalculationOptions
    {
        return new CalculationOptions($this->ephemeris);
    }
}

dataset('rise cases', function () {
    $cases = [];

    foreach (riseOracleBodies() as $body) {
        $cases["body {$body->name}"] = [new RiseCase($body)];
    }

    foreach (DiscMode::cases() as $mode) {
        $cases["disc {$mode->name} Sun"] = [new RiseCase(disc: $mode)];
        $cases["disc {$mode->name} Moon"] = [new RiseCase(PlanetBody::MOON, disc: $mode)];
        $cases["disc {$mode->name} no refraction"] = [new RiseCase(disc: $mode, refraction: false)];
    }
    $cases['atmosphere'] = [new RiseCase(pressure: 980.5, temperature: -12.0)];
    $cases['atmosphere no refraction'] = [new RiseCase(PlanetBody::VENUS, pressure: 1030.0, temperature: 30.0, refraction: false)];
    $cases['pressure 0 (estimated from elevation)'] = [new RiseCase(PlanetBody::JUPITER, elevation: 2500.0, pressure: 0.0)];

    foreach ([
        ['equator', 0.0, 0.0], ['Quito', -78.4678, -0.1807], ['Cape Town', 18.4241, -33.9249], ['Reykjavik', -21.9426, 64.1466],
        ['Tromso', 18.9553, 69.6496], ['Longyearbyen', 15.6267, 78.2232], ['McMurdo', 166.6863, -77.8419], ['near pole', 0.0, 89.5],
    ] as [$place, $lon, $lat]) {
        foreach (['2026-06-21', '2026-12-21', '2026-03-20'] as $date) {
            $cases["{$place} {$date} Sun"] = [new RiseCase(start: $date, latitude: $lat, longitude: $lon, elevation: 0.0, days: 5)];
        }
        $cases["{$place} Moon 10 days"] = [new RiseCase(PlanetBody::MOON, '2026-12-01', $lat, $lon, 0.0, 10)];
    }
    $cases['polar night long window (circumpolar shortcut)'] = [new RiseCase(start: '2026-11-20', latitude: 78.2232, longitude: 15.6267, elevation: 0.0, days: 40)];
    $cases['polar night until the Sun returns'] = [new RiseCase(start: '2026-12-01', latitude: 78.2232, longitude: 15.6267, elevation: 0.0, days: 90)];
    $cases['end of the midnight Sun'] = [new RiseCase(start: '2026-08-01', latitude: 78.2232, longitude: 15.6267, elevation: 0.0, days: 30)];
    $cases['polar day long window Moon'] = [new RiseCase(PlanetBody::MOON, '2026-05-01', 78.2232, 15.6267, 0.0, 30, DiscMode::CENTER)];
    $cases['high latitude Pluto (small dayfrac)'] = [new RiseCase(PlanetBody::PLUTO, latitude: 69.6496, longitude: 18.9553, elevation: 0.0, days: 4)];

    foreach (['1582-10-01', '1200-06-15', '0800-01-01', '-0500-03-15', '2400-07-01', '2999-12-25'] as $date) {
        $cases["date {$date} Sun"] = [new RiseCase(start: $date)];
        $cases["date {$date} Moon"] = [new RiseCase(PlanetBody::MOON, $date)];
    }

    $cases['window 20 days Mars'] = [new RiseCase(PlanetBody::MARS, days: 20)];
    $cases['window 30 days Moon'] = [new RiseCase(PlanetBody::MOON, days: 30)];
    $cases['from local midnight New York'] = [new RiseCase(start: '2026-12-19 05:00:00', latitude: 40.7484, longitude: -73.9857, elevation: 10.0)];
    $cases['from local midnight Tokyo'] = [new RiseCase(PlanetBody::MOON, '2026-07-03 15:00:00', 35.6895, 139.6917, 0.0)];
    $cases['from local midnight Kolkata Hindu'] = [new RiseCase(start: '2026-02-28 18:30:00', latitude: 22.5726, longitude: 88.3639, elevation: 0.0, disc: DiscMode::HINDU)];

    $cases['fixed star Sirius'] = [new RiseCase('Sirius', '2026-01-01', 52.0, 21.0, 0.0)];
    $cases['fixed star Canopus (never rises at 52 N)'] = [new RiseCase('Canopus', '2026-01-01', 52.0, 21.0, 0.0)];

    $cases['Moshier'] = [new RiseCase(PlanetBody::MOON, ephemeris: EphemerisKind::MOSHIER)];
    $cases['JPL (file missing)'] = [new RiseCase(ephemeris: EphemerisKind::JPL)];

    return $cases;
});

it('finds the rises and settings swetest -rise finds', function (RiseCase $c) {
    if ($c->ephemeris === EphemerisKind::JPL) {
        allowEphemerisFallback(); // the JPL file is missing on purpose
    }
    $service = app(RiseTransitService::class);
    $expected = array_values(array_filter(
        SwetestOracle::riseSets($c->swetestArgs()),
        fn (array $p) => $p['rise'] !== null || $p['set'] !== null, // swetest's "-  -" line for days without either
    ));

    $jd = Calendar::julianDay($c->at());
    $actual = $service->riseSets($c->body, $jd, $jd + $c->days, $c->geo(), RiseTransitService::riseFlags($c->disc, $c->refraction), $c->pressure, $c->temperature, $c->options());

    expectOracleTimes($actual, $expected);
})->with('rise cases');

it('finds in one step what swetest -rise -n1 prints', function (RiseCase $c) {
    $c->days = 1;
    $expected = SwetestOracle::riseSets($c->swetestArgs());
    $jd = Calendar::julianDay($c->at());

    $step = app(RiseTransitService::class)->riseSet($c->body, $jd, $c->geo(), RiseTransitService::riseFlags($c->disc, $c->refraction), $c->pressure, $c->temperature, $c->options());

    expect($expected)->toHaveCount(1);
    if ($expected[0]['rise'] === null && $expected[0]['set'] === null) {
        expect($step)->toBeNull();
    } else {
        expectOracleTimes([$step], $expected);
    }
})->with([
    'Sun' => [new RiseCase],
    'Moon centre' => [new RiseCase(PlanetBody::MOON, disc: DiscMode::CENTER)],
    'Sirius (set before rise)' => [new RiseCase('Sirius', '2026-01-01', 52.0, 21.0, 0.0)],
    'polar night' => [new RiseCase(start: '2026-12-19', latitude: 78.2232, longitude: 15.6267, elevation: 0.0)],
    'polar day Sun Tromso' => [new RiseCase(start: '2026-06-21', latitude: 69.6496, longitude: 18.9553, elevation: 0.0)],
]);

dataset('meridian cases', function () {
    $cases = [];
    foreach (riseOracleBodies() as $body) {
        $cases["body {$body->name}"] = [new RiseCase($body, elevation: 0.0, days: 2)];
    }
    foreach ([['equator', 0.0, 0.0], ['Tromso', 18.9553, 69.6496], ['McMurdo', 166.6863, -77.8419], ['near pole', 0.0, 89.5]] as [$place, $lon, $lat]) {
        $cases["{$place} Sun"] = [new RiseCase(start: '2026-06-21', latitude: $lat, longitude: $lon, elevation: 0.0, days: 3)];
        $cases["{$place} Moon"] = [new RiseCase(PlanetBody::MOON, '2026-12-21', $lat, $lon, 0.0, 3)];
    }
    $cases['count 1'] = [new RiseCase(elevation: 0.0, days: 1)];
    $cases['count 20 Venus'] = [new RiseCase(PlanetBody::VENUS, elevation: 0.0, days: 20)];
    $cases['count 40 Moon'] = [new RiseCase(PlanetBody::MOON, elevation: 0.0, days: 40)];
    $cases['elevation'] = [new RiseCase(PlanetBody::SATURN, latitude: 40.0, longitude: -105.0, elevation: 1600.0, days: 3)];
    $cases['from midday (first lower transit comes before the upper one)'] = [new RiseCase(start: '2026-12-19 12:00:00', elevation: 0.0, days: 3)];
    $cases['date 1200'] = [new RiseCase(start: '1200-06-15', elevation: 0.0, days: 2)];
    $cases['date 0800 Moon'] = [new RiseCase(PlanetBody::MOON, '0800-01-01', 52.0, 21.0, 0.0, 2)];
    $cases['date -500'] = [new RiseCase(start: '-0500-03-15', latitude: 52.0, longitude: 21.0, elevation: 0.0, days: 2)];
    $cases['date 2999'] = [new RiseCase(PlanetBody::MOON, '2999-12-25', elevation: 0.0, days: 2)];
    $cases['fixed star Sirius'] = [new RiseCase('Sirius', '2026-01-01', 52.0, 21.0, 0.0, 3)];
    $cases['Moshier'] = [new RiseCase(PlanetBody::MARS, elevation: 0.0, days: 2, ephemeris: EphemerisKind::MOSHIER)];
    $cases['JPL (file missing)'] = [new RiseCase(elevation: 0.0, days: 2, ephemeris: EphemerisKind::JPL)];

    return $cases;
});

it('finds the meridian transits swetest -metr finds', function (RiseCase $c) {
    if ($c->ephemeris === EphemerisKind::JPL) {
        allowEphemerisFallback(); // the JPL file is missing on purpose
    }
    // swetest prints "-" for an upper transit that comes after the lower one (a search started
    // between them); the service pairs each upper transit with the lower transit after it
    $expected = array_values(array_filter(
        SwetestOracle::transits($c->swetestArgs(rise: false)),
        fn (array $p) => $p['upper'] !== null && $p['lower'] !== null,
    ));

    $actual = app(RiseTransitService::class)->transits($c->body, Calendar::julianDay($c->at()), $c->geo(), count($expected), $c->options());

    expect($expected)->not->toBeEmpty();
    expectOracleTimes($actual, $expected);
})->with('meridian cases');

it('returns the requested number of transits also from between an upper and a lower transit', function () {
    $c = new RiseCase(start: '2026-12-19 12:00:00', elevation: 0.0, days: 3);
    $swetest = SwetestOracle::transits($c->swetestArgs(rise: false));

    $actual = app(RiseTransitService::class)->transits($c->body, Calendar::julianDay($c->at()), $c->geo(), 3, $c->options());

    expect($swetest[0]['upper'])->toBeNull()
        ->and($actual)->toHaveCount(3)
        ->and(array_map(fn (array $t) => $t['upper'] < $t['lower'], $actual))->toBe([true, true, true]);
});
