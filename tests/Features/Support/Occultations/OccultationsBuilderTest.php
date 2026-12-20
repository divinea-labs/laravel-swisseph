<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Enums\EphemerisKind;
use DivineaLabs\Swisseph\Enums\FixedStar;
use DivineaLabs\Swisseph\Enums\OccultationScope;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Exceptions\InvalidLocationException;
use DivineaLabs\Swisseph\Exceptions\InvalidStepCountException;
use DivineaLabs\Swisseph\Exceptions\OccultationTargetNotSetException;
use DivineaLabs\Swisseph\Exceptions\UnsupportedEventBodyException;
use DivineaLabs\Swisseph\Facades\Swisseph;
use DivineaLabs\Swisseph\Native\CalculationOptions;
use DivineaLabs\Swisseph\Native\Library;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

afterEach(fn () => Carbon::setTestNow());

it('throws when no target is set', function () {
    Swisseph::occultations()->from('2024-01-01')->get();
})->throws(OccultationTargetNotSetException::class);

it('searches a star or a body, the last one set', function () {
    $star = Swisseph::occultations()->forBody(PlanetBody::MARS)->forStar(FixedStar::SPICA)->from('2024-01-01')->get()->first();
    $body = Swisseph::occultations()->forStar(FixedStar::SPICA)->forBody(PlanetBody::MARS)->from('2024-01-01')->get()->first();
    $named = Swisseph::occultations()->forStar('Spica')->from('2024-01-01')->get()->first();

    expect($star?->julianDay)->toBe($named?->julianDay)
        ->and($body?->maxAt->format('Y-m-d'))->toBe('2024-05-05')
        ->and($star?->julianDay)->not->toBe($body?->julianDay);
});

it('is global by default and local at a place (latitude first)', function () {
    $global = Swisseph::occultations()->forStar(FixedStar::ALDEBARAN)->from('2034-01-01')->get()->first();
    $local = Swisseph::occultations()->forStar(FixedStar::ALDEBARAN)->local(52.2297, 21.0122, 100.0)->from('2034-01-01')->get()->first();
    $globalAgain = Swisseph::occultations()->forStar(FixedStar::ALDEBARAN)->local(52.2297, 21.0122)->global()->from('2034-01-01')->get()->first();

    expect($global?->scope)->toBe(OccultationScope::GLOBAL)
        ->and($local?->scope)->toBe(OccultationScope::LOCAL)
        ->and($local?->isLocal())->toBeTrue()
        ->and($local?->coreShadowKm)->toBeNull()
        ->and($globalAgain?->julianDay)->toBe($global?->julianDay);
});

it('searches backward', function () {
    $events = Swisseph::occultations()->forBody(PlanetBody::MARS)->from('2024-01-01')->backward()->count(2)->get()->all();

    expect($events)->toHaveCount(2)
        ->and($events[0]->julianDay)->toBeGreaterThan($events[1]->julianDay)
        ->and($events[0]->maxAt->lessThan(Carbon::parse('2024-01-01', 'UTC')))->toBeTrue();
});

it('searches from now by default', function () {
    Carbon::setTestNow(Carbon::parse('2024-01-01', 'UTC'));

    expect(Swisseph::occultations()->forBody(PlanetBody::MARS)->get()->first()?->maxAt->format('Y-m-d'))->toBe('2024-05-05');
});

it('uses the ephemeris of the options', function () {
    $swiss = Swisseph::occultations()->forBody(PlanetBody::MARS)->from('2024-01-01')->get()->first();
    $moshier = Swisseph::occultations()->forBody(PlanetBody::MARS)->from('2024-01-01')->options(new CalculationOptions(EphemerisKind::MOSHIER))->get()->first();

    expect($moshier?->julianDay)->not->toBe($swiss?->julianDay)
        ->and(abs($moshier->julianDay - $swiss->julianDay) * 86400)->toBeLessThan(5.0);
});

it('rejects a count below one, an invalid place and bodies the Moon cannot occult', function (Closure $call, string $exception) {
    expect($call)->toThrow($exception);
})->with([
    'count 0' => [fn () => Swisseph::occultations()->count(0), InvalidStepCountException::class],
    'latitude 120' => [fn () => Swisseph::occultations()->local(120.0, 21.0), InvalidLocationException::class],
    'the Moon' => [fn () => Swisseph::occultations()->forBody(PlanetBody::MOON)->get(), UnsupportedEventBodyException::class],
    'the Earth' => [fn () => Swisseph::occultations()->forBody(PlanetBody::EARTH)->get(), UnsupportedEventBodyException::class],
]);
