<?php

declare(strict_types=1);

use Carbon\Carbon;
use DivineaLabs\Swisseph\Data\AstroTimeFrame;
use DivineaLabs\Swisseph\Data\Frame\BodyPosition;
use DivineaLabs\Swisseph\Data\Frame\BodyRef;
use DivineaLabs\Swisseph\Data\Frame\GeoPosition;
use DivineaLabs\Swisseph\Enums\ObserverPosition;
use DivineaLabs\Swisseph\Enums\PlanetBody;
use DivineaLabs\Swisseph\Enums\Section;
use DivineaLabs\Swisseph\Enums\Sidereal;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Native\Positions\PositionsRequest;
use DivineaLabs\Swisseph\Native\Positions\PositionsService;
use DivineaLabs\Swisseph\Tests\Support\SwetestOracle;

beforeEach(function () {
    requireNativeLibrary();
    config()->set('swisseph.library', nativeLibraryPath());
    config()->set('swisseph.ephemeris_dir', nativeEpheDir());
    app()->instance(Library::class, new Library);
});

const SECTIONS_ORACLE_WARSAW = [52.2297, 21.0122, 100.0];

/** @param array<string, mixed> $request named PositionsRequest arguments beyond at/bodies */
function sectionsOracleFrame(array $request = [], array $bodies = []): AstroTimeFrame
{
    return app(PositionsService::class)->frame(new PositionsRequest(...[
        'at' => Carbon::parse('2024-01-01 12:00', 'UTC'),
        'bodies' => $bodies !== [] ? $bodies : PositionsRequest::defaultBodies(),
        ...$request,
    ]));
}

function sectionsWarsaw(): GeoPosition
{
    return new GeoPosition(...SECTIONS_ORACLE_WARSAW);
}

/**
 * swetest rows for 1 Jan 2024 12:00 UT, paired with the frame's bodies in order.
 *
 * @param  list<string>  $args
 * @return list<array{0: string, 1: list<float>, 2: BodyPosition}>
 */
function sectionsOracleRows(AstroTimeFrame $frame, array $args): array
{
    $rows = SwetestOracle::positions(array_merge(['b1.1.2024', 'ut12', 'head'], $args));
    $bodies = array_values($frame->bodies);
    expect($rows)->toHaveCount(count($bodies));

    return array_map(static fn (array $row, $body): array => [$row['name'], $row['values'], $body], $rows, $bodies);
}

/** Ecliptic longitude, latitude, distance and speeds against -fPlbRss. */
function expectSectionsEcliptic(AstroTimeFrame $frame, array $args): void
{
    foreach (sectionsOracleRows($frame, array_merge(['fPlbRss'], $args)) as [$name, $v, $body]) {
        $e = $body->ecliptic;
        expect($e->longitude)->toEqualWithDelta($v[0], 1e-7, "{$name} longitude")
            ->and($e->latitude)->toEqualWithDelta($v[1], 1e-7, "{$name} latitude")
            ->and($e->distance)->toEqualWithDelta($v[2], max(1e-9, abs($v[2]) * 1e-9), "{$name} distance")
            ->and($e->longitudeSpeed)->toEqualWithDelta($v[3], 1e-7, "{$name} longitude speed")
            ->and($e->latitudeSpeed)->toEqualWithDelta($v[4], 1e-7, "{$name} latitude speed")
            ->and($e->distanceSpeed)->toEqualWithDelta($v[5], 1e-9, "{$name} distance speed");
    }
}

/** Right ascension and declination with their speeds against -fPadss (decimal degrees). */
function expectSectionsEquatorial(AstroTimeFrame $frame, array $args): void
{
    foreach (sectionsOracleRows($frame, array_merge(['fPadss'], $args)) as [$name, $v, $body]) {
        $q = $body->equatorial;
        expect($q)->not->toBeNull()
            ->and($q->rightAscension)->toEqualWithDelta($v[0], 1e-7, "{$name} right ascension")
            ->and($q->declination)->toEqualWithDelta($v[1], 1e-7, "{$name} declination")
            ->and($q->rightAscensionSpeed)->toEqualWithDelta($v[2], 1e-7, "{$name} right ascension speed")
            ->and($q->declinationSpeed)->toEqualWithDelta($v[3], 1e-7, "{$name} declination speed");
    }
}

it('computes equatorial coordinates and speeds like swetest -fadR', function () {
    $frame = sectionsOracleFrame(['sections' => [Section::EQUATORIAL]]);

    expectSectionsEquatorial($frame, ['p0123456789mtA']);
    // distance and its speed in the equatorial frame are the ecliptic ones (-fR)
    foreach (sectionsOracleRows($frame, ['p0123456789mtA', 'fPRss']) as [$name, $v, $body]) {
        expect($body->equatorial->distance)->toEqualWithDelta($v[0], max(1e-9, abs($v[0]) * 1e-9), "{$name} distance")
            ->and($body->equatorial->distanceSpeed)->toEqualWithDelta($v[1], 1e-9, "{$name} distance speed");
    }
});

it('computes horizontal coordinates at Warsaw like swetest -fihk', function (array $request, array $args) {
    $frame = sectionsOracleFrame(['location' => sectionsWarsaw(), 'sections' => [Section::HORIZONTAL], ...$request]);
    [$lat, $lon, $elev] = SECTIONS_ORACLE_WARSAW;

    foreach (sectionsOracleRows($frame, array_merge(['p0123456789mtA', 'fPihk', "geopos{$lon},{$lat},{$elev}"], $args)) as [$name, $v, $body]) {
        $h = $body->horizontal;
        expect($h)->not->toBeNull()
            ->and($h->azimuth)->toEqualWithDelta($v[0], 1e-7, "{$name} azimuth")
            ->and($h->trueAltitude)->toEqualWithDelta($v[1], 1e-7, "{$name} true altitude")
            ->and($h->apparentAltitude)->toEqualWithDelta($v[2], 1e-7, "{$name} apparent altitude");
    }
})->with([
    'standard atmosphere' => [[], []],
    'given pressure and temperature' => [['atmosphere' => ['pressure' => 990.0, 'temperature' => -5.0]], ['at990,-5']],
    // swetest takes the horizontal position from the topocentric apparent equator of date whatever the observer
    'heliocentric observer' => [['observer' => ObserverPosition::HELIOCENTRIC], []],
]);

it('computes ecliptic and equatorial cartesian coordinates like swetest -fXs and -fxs', function () {
    $frame = sectionsOracleFrame(['sections' => [Section::CARTESIAN]]);
    $keys = ['x', 'y', 'z', 'dx', 'dy', 'dz'];

    foreach (['fPXs' => 'ecliptic', 'fPxs' => 'equatorial'] as $format => $plane) {
        foreach (sectionsOracleRows($frame, ['p0123456789mtA', $format]) as [$name, $v, $body]) {
            expect($body->cartesian)->not->toBeNull()
                ->and(array_keys($body->cartesian->{$plane}))->toBe($keys);
            foreach ($keys as $i => $key) {
                expect($body->cartesian->{$plane}[$key])->toEqualWithDelta($v[$i], 1e-9, "{$name} {$plane} {$key}");
            }
        }
    }
});

it('computes ecliptic and equatorial positions for every observer like swetest', function (ObserverPosition $observer, ?PlanetBody $center, array $args) {
    $bodies = [BodyRef::planet(PlanetBody::MOON), BodyRef::planet(PlanetBody::JUPITER), BodyRef::asteroid(433)];
    $frame = sectionsOracleFrame([
        'location' => new GeoPosition(52.0, 21.0, 100.0),
        'observer' => $observer,
        'center' => $center,
        'sections' => [Section::EQUATORIAL],
    ], $bodies);

    expect($frame->context->observer)->toBe($observer)
        ->and($frame->context->center)->toBe($center);
    expectSectionsEcliptic($frame, array_merge(['p15s', 'xs433'], $args));
    expectSectionsEquatorial($frame, array_merge(['p15s', 'xs433'], $args));
})->with([
    'geocentric' => [ObserverPosition::GEOCENTRIC, null, []],
    'topocentric' => [ObserverPosition::TOPOCENTRIC, null, ['topo21,52,100']],
    'heliocentric' => [ObserverPosition::HELIOCENTRIC, null, ['hel']],
    'barycentric' => [ObserverPosition::BARYCENTRIC, null, ['bary']],
    'Mars-centric' => [ObserverPosition::PLANETOCENTRIC, PlanetBody::MARS, ['pc4']],
]);

it('computes sidereal positions with a standard and a custom ayanamsha like swetest', function (array $request, array $args) {
    $frame = sectionsOracleFrame(['sections' => [Section::EQUATORIAL], ...$request]);
    $ayanamsha = SwetestOracle::positions(['b1.1.2024', 'ut12', 'head', 'pb', 'fPl', ...$args])[0]['values'][0];

    expect($frame->context->ayanamsha)->toEqualWithDelta($ayanamsha, 1e-7);
    expectSectionsEcliptic($frame, array_merge(['p0123456789mtA'], $args));
    expectSectionsEquatorial($frame, array_merge(['p0123456789mtA'], $args));
})->with([
    'Lahiri' => [['sidereal' => Sidereal::LAHIRI], ['sid1']],
    'custom' => [['ayanT0' => 2451545.0, 'ayan0' => 23.5], ['sidudef2451545.0,23.5,jdisut']],
]);

it('computes differences and midpoints to the Sun like swetest -d0 and -D0', function (string $relation, string $arg) {
    $bodies = [BodyRef::planet(PlanetBody::SUN), BodyRef::planet(PlanetBody::MOON), BodyRef::planet(PlanetBody::JUPITER), BodyRef::star('Spica')];
    $frame = sectionsOracleFrame([
        'sections' => [Section::EQUATORIAL],
        'relation' => [BodyRef::planet(PlanetBody::SUN), $relation],
    ], array_slice($bodies, 0, 3));

    expectSectionsEcliptic($frame, ['p015', $arg]);
    expectSectionsEquatorial($frame, ['p015', $arg]);

    $star = sectionsOracleFrame(['relation' => [BodyRef::planet(PlanetBody::SUN), $relation]], [$bodies[3]]);
    expectSectionsEcliptic($star, ['pf', 'xfSpica', $arg]);
})->with([
    'difference' => ['difference', 'd0'],
    'midpoint' => ['midpoint', 'D0'],
]);

it('reports the obliquity and nutation of the date in sidereal frames like swetest -po and -pn without -sid', function (array $request) {
    $o = sectionsOracleFrame($request)->obliquity;
    $obl = SwetestOracle::positions(['b1.1.2024', 'ut12', 'head', 'po', 'fPlb'])[0]['values'];
    $nut = SwetestOracle::positions(['b1.1.2024', 'ut12', 'head', 'pn', 'fPlb'])[0]['values'];

    expect($o->true)->toEqualWithDelta($obl[0], 1e-7)
        ->and($o->mean)->toEqualWithDelta($obl[1], 1e-7)
        ->and($o->nutationLongitude)->toEqualWithDelta($nut[0], 1e-7)
        ->and($o->nutationObliquity)->toEqualWithDelta($nut[1], 1e-7);
})->with([
    'Lahiri' => [['sidereal' => Sidereal::LAHIRI]],
    'custom ayanamsha' => [['ayanT0' => 2451545.0, 'ayan0' => 23.5]],
]);
