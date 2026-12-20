<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\HeliacalEventData;
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Enums\FixedStar;
use DivineaLabs\Swisseph\Enums\HeliacalEventType;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Exceptions\CalculationFailedException;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Calendar;
use DivineaLabs\Swisseph\Support\Heliacal\HeliacalBuilder;
use DivineaLabs\Swisseph\Tests\Support\SwetestOracle;

/*
 * Heliacal events against swetest -hev (same pin): every case of the 0.x parity dataset
 * (FfiHeliacalOrbitalParityTest, deleted) that still means something in 1.0 (the Sun, no body and
 * no start date are rejected by the builder now). Times agree within 0.1 s (swetest prints
 * tenths of a second), durations within swetest's printed 0.1 min. Where swetest prints the
 * library's message instead of an event (Neptune from Warsaw, an unknown star), 1.0 throws it.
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

final class HeliacalCase
{
    /** @var list<string> swetest's -at / -obs / -opt arguments */
    public array $models = [];

    /** @var list<Closure(HeliacalBuilder): HeliacalBuilder> */
    public array $configure = [];

    public function __construct(
        public PlanetBody|FixedStar|string $target = PlanetBody::VENUS,
        public string $start = '2026-01-01 00:00:00',
        public float $latitude = 52.2297,
        public float $longitude = 21.0122,
        public float $elevation = 100.0,
        public int $count = 1,
        public EphemerisKind $ephemeris = EphemerisKind::SWISS,
    ) {}

    public function atmosphere(float $pressure, float $temperature, float $humidity, float $visibility): self
    {
        $this->models[] = "at{$pressure},{$temperature},{$humidity},{$visibility}";
        $this->configure[] = fn (HeliacalBuilder $b) => $b->atmosphere(pressureHpa: $pressure, temperatureC: $temperature, humidityPercent: $humidity, visualRangeKm: $visibility);

        return $this;
    }

    public function observer(float $age, float $snellen): self
    {
        $this->models[] = "obs{$age},{$snellen}";
        $this->configure[] = fn (HeliacalBuilder $b) => $b->withObserver($age, $snellen);

        return $this;
    }

    public function optics(float $age, float $snellen, bool $binocular, float $magnification, float $diameter, float $transmission): self
    {
        $this->models[] = "opt{$age},{$snellen},".($binocular ? 1 : 0).",{$magnification},{$diameter},{$transmission}";
        $this->configure[] = fn (HeliacalBuilder $b) => $b->withOptics($age, $snellen, $binocular, $magnification, $diameter, $transmission);

        return $this;
    }

    public function at(): Carbon
    {
        return Carbon::parse($this->start, 'UTC');
    }

    public function builder(): HeliacalBuilder
    {
        $builder = app(HeliacalBuilder::class)
            ->location($this->latitude, $this->longitude, $this->elevation)
            ->from($this->at())
            ->count($this->count)
            ->options(new CalculationOptions($this->ephemeris));
        $builder = $this->target instanceof PlanetBody ? $builder->forBody($this->target) : $builder->forStar($this->target);
        foreach ($this->configure as $configure) {
            $builder = $configure($builder);
        }

        return $builder;
    }

    /** @return list<string> */
    public function swetestArgs(): array
    {
        return [
            'hev',
            ...($this->target instanceof PlanetBody
                ? [SwetestOracle::bodyArgument($this->target)]
                : ['pf', 'xf'.($this->target instanceof FixedStar ? $this->target->value : $this->target)]),
            "geopos{$this->longitude},{$this->latitude},{$this->elevation}",
            'b'.SwetestOracle::dateArgument($this->at()),
            'ut'.$this->at()->format('H:i:s'),
            "n{$this->count}",
            ...$this->models,
            ...match ($this->ephemeris) {
                EphemerisKind::SWISS => [],
                EphemerisKind::MOSHIER => ['emos'],
                EphemerisKind::JPL => ['ejpl'],
            },
        ];
    }
}

dataset('heliacal cases', function () {
    $cases = [];

    // Every body the library computes heliacal events for: the Moon, Mercury and Venus take
    // their own branch of the synodic-cycle listing.
    foreach ([PlanetBody::MOON, PlanetBody::MERCURY, PlanetBody::VENUS, PlanetBody::MARS, PlanetBody::JUPITER, PlanetBody::SATURN, PlanetBody::URANUS, PlanetBody::NEPTUNE] as $body) {
        $cases["body {$body->name}"] = [new HeliacalCase($body)];
    }

    foreach ([FixedStar::SIRIUS, FixedStar::ALDEBARAN, FixedStar::SPICA, FixedStar::REGULUS] as $star) {
        $cases["star {$star->name}"] = [new HeliacalCase($star)];
    }
    $cases['star raw name'] = [new HeliacalCase('Arcturus')];
    $cases['star unknown (library error)'] = [new HeliacalCase('NoSuchStar')];

    $cases['Venus count 3'] = [new HeliacalCase(PlanetBody::VENUS, count: 3)];
    $cases['Mercury count 3'] = [new HeliacalCase(PlanetBody::MERCURY, count: 3)];
    $cases['Moon count 4'] = [new HeliacalCase(PlanetBody::MOON, count: 4)];
    $cases['Sirius count 2'] = [new HeliacalCase(FixedStar::SIRIUS, count: 2)];

    $cases['atmosphere'] = [(new HeliacalCase(PlanetBody::VENUS))->atmosphere(1000.0, 25.0, 60.0, 0.0)];
    $cases['atmosphere visual range'] = [(new HeliacalCase(PlanetBody::JUPITER))->atmosphere(1013.25, 10.0, 30.0, 40.0)];
    $cases['atmosphere zero pressure (library default)'] = [(new HeliacalCase(PlanetBody::MARS, latitude: 52.0, longitude: 21.0, elevation: 2500.0))->atmosphere(0.0, 0.0, 0.0, 0.0)];
    $cases['observer'] = [(new HeliacalCase(PlanetBody::MOON))->observer(60.0, 0.8)];
    $cases['optics binocular'] = [(new HeliacalCase(FixedStar::SIRIUS))->optics(30.0, 1.0, true, 7.0, 50.0, 0.8)];
    $cases['optics telescope'] = [(new HeliacalCase(PlanetBody::SATURN))->optics(45.0, 1.2, false, 40.0, 100.0, 0.9)];
    $cases['all models'] = [(new HeliacalCase(PlanetBody::MERCURY))->atmosphere(990.0, 5.0, 70.0, 20.0)->observer(25.0, 1.5)->optics(25.0, 1.5, true, 10.0, 42.0, 0.85)];

    $cases['equator Venus'] = [new HeliacalCase(PlanetBody::VENUS, latitude: 0.0, longitude: 0.0, elevation: 0.0)];
    $cases['southern Moon'] = [new HeliacalCase(PlanetBody::MOON, latitude: -33.9249, longitude: 18.4241, elevation: 0.0)];
    $cases['high latitude Jupiter'] = [new HeliacalCase(PlanetBody::JUPITER, latitude: 69.6496, longitude: 18.9553, elevation: 0.0)];
    $cases['date 1200 Venus'] = [new HeliacalCase(PlanetBody::VENUS, '1200-06-15')];
    $cases['date -500 Sirius (Egypt)'] = [new HeliacalCase(FixedStar::SIRIUS, '-0500-01-01', 30.0444, 31.2357, 20.0)];
    $cases['date 2400 Mars'] = [new HeliacalCase(PlanetBody::MARS, '2400-01-01')];
    $cases['start time of day'] = [new HeliacalCase(PlanetBody::MOON, '2026-01-19 18:45:30')];

    $cases['Moshier'] = [new HeliacalCase(PlanetBody::VENUS, ephemeris: EphemerisKind::MOSHIER)];
    $cases['JPL (file missing)'] = [new HeliacalCase(PlanetBody::MARS, ephemeris: EphemerisKind::JPL)];

    return $cases;
});

it('finds the heliacal events swetest -hev prints', function (HeliacalCase $c) {
    if ($c->ephemeris === EphemerisKind::JPL) {
        allowEphemerisFallback(); // the JPL file is missing on purpose
    }
    $expected = SwetestOracle::heliacalEvents($c->swetestArgs());
    if ($expected['error'] !== null) {
        // swetest prints the library's message and stops; 1.0 throws it
        expect(fn () => $c->builder()->get())->toThrow(CalculationFailedException::class, $expected['error']);

        return;
    }
    expect($expected['events'])->not->toBeEmpty();

    $actual = $c->builder()->get()->all();

    expect($actual)->toHaveCount(count($expected['events']));
    foreach ($expected['events'] as $i => $e) {
        $event = $actual[$i];
        expect($event)->toBeInstanceOf(HeliacalEventData::class)
            ->and($event->body)->toBe($e['name'])
            ->and($event->type)->toBe(HeliacalEventType::from(str_replace(' ', '_', $e['phrase'])), "event {$i}")
            ->and(abs($event->julianDay - $e['jd']) * 86400)->toBeLessThanOrEqual(0.1, "event {$i} start")
            ->and(abs(Calendar::julianDay($event->at) - $e['jd']) * 86400)->toBeLessThanOrEqual(0.1, "event {$i} at")
            ->and(abs(Calendar::julianDay($event->optimumAt) - $e['optimum']) * 86400)->toBeLessThanOrEqual(0.1, "event {$i} optimum")
            ->and(abs(Calendar::julianDay($event->endAt) - $e['end']) * 86400)->toBeLessThanOrEqual(0.1, "event {$i} end")
            ->and(abs($event->durationMinutes - $e['minutes']))->toBeLessThanOrEqual(0.05 + 1e-9, "event {$i} duration");
    }
})->with('heliacal cases');
