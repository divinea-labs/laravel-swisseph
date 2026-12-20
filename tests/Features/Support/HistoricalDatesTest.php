<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Support\Eclipses\EclipsesBuilder;
use DivineaLabs\Swisseph\Support\Heliacal\HeliacalBuilder;
use DivineaLabs\Swisseph\Support\Meridian\MeridianTransitBuilder;
use DivineaLabs\Swisseph\Support\Occultations\OccultationsBuilder;
use DivineaLabs\Swisseph\Support\Rising\RisingsBuilder;

/*
 * Events before the Gregorian reform, before the year 1000 and BCE come back with proleptic
 * Gregorian dates (Carbon's calendar). Expected values: swetest with "greg" dates.
 */

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
});

function historicalDatesYmdhis(?Carbon $at): ?string
{
    return $at?->format('Y-m-d H:i:s');
}

it('returns solar eclipses before 1582 with Gregorian dates', function () {
    $global = app(EclipsesBuilder::class)->solar()->global()->from('1200-01-01')->count(2)->get()->all();
    $local = app(EclipsesBuilder::class)->solar()->local(52.0, 21.0)->from('1200-01-01')->count(1)->get()->first();

    expect(array_map(fn ($e) => historicalDatesYmdhis($e->maxAt), $global))->toBe(['1200-01-24 23:33:12', '1200-07-19 22:07:35'])
        ->and(historicalDatesYmdhis($local?->maxAt))->toBe('1201-12-04 11:23:20');
});

it('returns BCE lunar eclipses', function () {
    $eclipse = app(EclipsesBuilder::class)->lunar()->global()->from('-0500-01-01')->count(1)->get()->first();

    expect(historicalDatesYmdhis($eclipse?->maxAt))->toBe('-0500-05-10 05:28:09');
});

it('returns BCE occultations', function () {
    $global = app(OccultationsBuilder::class)->forBody(PlanetBody::VENUS)->global()->from('-0500-01-01')->count(1)->get()->first();
    $local = app(OccultationsBuilder::class)->forBody(PlanetBody::VENUS)->local(52.0, 21.0)->from('-0500-01-01')->count(1)->get()->first();

    expect(historicalDatesYmdhis($global?->maxAt))->toBe('-0500-08-25 09:49:38')
        ->and(historicalDatesYmdhis($local?->maxAt))->toBe('-0500-08-25 08:22:19');
});

it('returns BCE risings and settings', function () {
    $result = app(RisingsBuilder::class)->at('-0500-01-01')->location(52.0, 21.0)->get();

    expect(historicalDatesYmdhis($result->rise()?->utcAt))->toBe('-0500-01-01 06:56:26')
        ->and(historicalDatesYmdhis($result->set()?->utcAt))->toBe('-0500-01-01 14:34:42')
        ->and($result->utcDate)->toBe('-0500-01-01');
});

it('returns meridian transits before the year 1000', function () {
    $transit = app(MeridianTransitBuilder::class)->location(52.0, 21.0)->forBody(PlanetBody::MOON)->from('0800-01-01')->count(1)->get()->first();

    expect(historicalDatesYmdhis($transit?->upperTransitAt))->toBe('0800-01-01 07:48:10')
        ->and($transit?->date)->toBe('0800-01-01');
});

it('returns heliacal events outside the years 1000 to 9999', function (string $from, string $expected) {
    $event = app(HeliacalBuilder::class)->location(52.0, 21.0)->forBody(PlanetBody::VENUS)->from($from)->get()->first();

    expect(historicalDatesYmdhis($event?->at))->toBe($expected);
})->with([
    'year 800' => ['0800-01-01', '0800-08-16 02:35:44'],
    'BCE' => ['-0500-01-01', '-0500-11-09 05:03:28'],
]);
