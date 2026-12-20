<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native;

use FFI;
use FFI\CData;

/**
 * Typed 1:1 wrappers over the Swiss Ephemeris C API (see swephprg.md).
 *
 * Framework-agnostic: no Laravel or Spatie dependencies. Every wrapper allocates the
 * maximum buffer size the documentation specifies and returns plain PHP values, so no
 * CData escapes this class.
 *
 * The C library keeps global state (ephe path, sidereal mode, topocentric position).
 * It is thread-local on Linux builds, but shared by everything in one thread: callers
 * set what they need before each computation.
 */
final class SwissEph
{
    /** Ephemeris bits of iflag (SEFLG_JPLEPH | SEFLG_SWIEPH | SEFLG_MOSEPH). */
    public const EPHEMERIS_MASK = 7;

    private const SERR_LEN = 256;

    /** Star name in/out buffers: the library writes "name,nomenclature" (2 * SE_MAX_STNAME). */
    private const STAR_LEN = 512;

    /**
     * The ephe path last set in this process (thread, under ZTS: PHP statics and the
     * library's TLS state are both per thread). Static, not per instance, because every
     * instance drives the same library state.
     */
    private static ?string $currentEphePath = null;

    /** The JPL file last set in this process (thread), like $currentEphePath. */
    private static ?string $currentJplFile = null;

    /**
     * By body: the last swe_calc_ut() the library computed with the Moshier Moon (semo file
     * missing), as [jdUt, flags asked without the coordinate-system bits, warning]. The library
     * answers a repeat of a body's last call (same date, same flags but for SEFLG_COORDSYS:
     * sweph.c swe_calc()'s save area) from its cache without the warning; this keeps it.
     * Static like $currentEphePath; cleared whenever the library state is reset (ephe path,
     * JPL file, close).
     *
     * @var array<int, array{float, int, string}>
     */
    private static array $moonSubstitutions = [];

    /** Scratch buffers reused by the TT wrappers (one synchronous C call at a time); never reassigned. */
    private CData $xx6;

    private CData $d1;

    /** The second output of calls with two (mooncross_node: longitude, latitude). */
    private CData $d1Second;

    private CData $serr;

    private CData $star;

    private CData $geo3;

    private CData $tret10;

    private CData $datm4;

    private CData $dobs6;

    private CData $dret50;

    /** Eclipse and occultation buffers, documented sizes: tret[10], attr[20], geopos[10]. */
    private CData $eclTret;

    private CData $eclAttr;

    private CData $eclGeo;

    public function __construct(private readonly FFI $ffi, ?string $ephePath = null)
    {
        $this->xx6 = $ffi->new('double[6]');
        $this->d1 = $ffi->new('double[1]');
        $this->d1Second = $ffi->new('double[1]');
        $this->serr = $ffi->new('char['.self::SERR_LEN.']');
        $this->star = $ffi->new('char['.self::STAR_LEN.']');
        $this->geo3 = $ffi->new('double[3]');
        $this->tret10 = $ffi->new('double[10]');
        $this->datm4 = $ffi->new('double[4]');
        $this->dobs6 = $ffi->new('double[6]');
        $this->dret50 = $ffi->new('double[50]');
        $this->eclTret = $ffi->new('double[10]');
        $this->eclAttr = $ffi->new('double[20]');
        $this->eclGeo = $ffi->new('double[10]');
        $this->setEphePath($ephePath ?? '');
    }

    /** Sets the ephe directory; a no-op when it is already the library's current one. */
    public function setEphePath(string $path): void
    {
        if (self::$currentEphePath === $path) {
            return;
        }
        $this->ffi->swe_set_ephe_path($path);
        self::$currentEphePath = $path;
        self::$moonSubstitutions = [];
    }

    public function close(): void
    {
        $this->ffi->swe_close();
        self::$currentEphePath = null;
        self::$currentJplFile = null;
        self::$moonSubstitutions = [];
    }

    public function version(): string
    {
        $buf = $this->charBuffer();
        $this->ffi->swe_version($buf);

        return FFI::string($buf);
    }

    // ---------- Time ----------

    public function julday(int $year, int $month, int $day, float $hour, int $calendar = Constants::SE_GREG_CAL): float
    {
        return $this->ffi->swe_julday($year, $month, $day, $hour, $calendar);
    }

    /** @return array{year: int, month: int, day: int, hour: float} */
    public function revjul(float $jd, int $calendar = Constants::SE_GREG_CAL): array
    {
        $y = $this->ffi->new('int');
        $m = $this->ffi->new('int');
        $d = $this->ffi->new('int');
        $h = $this->ffi->new('double');
        $this->ffi->swe_revjul($jd, $calendar, FFI::addr($y), FFI::addr($m), FFI::addr($d), FFI::addr($h));

        return ['year' => $y->cdata, 'month' => $m->cdata, 'day' => $d->cdata, 'hour' => $h->cdata];
    }

    /** Delta T in days. */
    public function deltatEx(float $jdUt, int $flags = Constants::SEFLG_SWIEPH): float
    {
        return $this->ffi->swe_deltat_ex($jdUt, $flags, $this->scratchSerr());
    }

    /** Greenwich apparent sidereal time in hours. */
    public function sidtime(float $jdUt): float
    {
        return $this->ffi->swe_sidtime($jdUt);
    }

    // ---------- Positions ----------

    /**
     * @return array{xx: list<float>, flags: int, warning: ?string}
     *                                                              xx = lon, lat, dist, lonSpeed, latSpeed, distSpeed (or RA/decl, x/y/z per flags);
     *                                                              flags = the flags actually used (compare ephemeris bits to detect a fallback).
     */
    public function calcUt(float $jdUt, int $body, int $flags): array
    {
        $serr = $this->scratchSerr();
        $rc = $this->ffi->swe_calc_ut($jdUt, $body, $flags, $this->xx6, $serr);
        $warning = $this->check($rc, $serr, "swe_calc_ut(body={$body})");
        if ($warning !== null || self::$moonSubstitutions !== []) { // the common case skips the call
            $warning = $this->moonSubstitution($jdUt, $body, $flags, $warning);
        }

        return ['xx' => $this->doubles($this->xx6, 6), 'flags' => $rc, 'warning' => $warning];
    }

    /**
     * @return array{xx: list<float>, flags: int, warning: ?string, name: string}
     *                                                                            name = "traditional,nomenclature" as resolved by the catalog.
     */
    public function fixstar2Ut(string $star, float $jdUt, int $flags): array
    {
        $name = $this->starBuffer($star);
        $serr = $this->scratchSerr();
        $rc = $this->ffi->swe_fixstar2_ut($name, $jdUt, $flags, $this->xx6, $serr);
        $warning = $this->check($rc, $serr, "swe_fixstar2_ut({$star})");

        return ['xx' => $this->doubles($this->xx6, 6), 'flags' => $rc, 'warning' => $warning, 'name' => FFI::string($name)];
    }

    public function planetName(int $body): string
    {
        $buf = $this->charBuffer();
        $this->ffi->swe_get_planet_name($body, $buf);

        return FFI::string($buf);
    }

    public function setSidMode(int $mode, float $t0 = 0.0, float $ayanT0 = 0.0): void
    {
        $this->ffi->swe_set_sid_mode($mode, $t0, $ayanT0);
    }

    public function ayanamsaExUt(float $jdUt, int $flags): float
    {
        $d = $this->ffi->new('double');
        $serr = $this->charBuffer();
        $rc = $this->ffi->swe_get_ayanamsa_ex_ut($jdUt, $flags, FFI::addr($d), $serr);
        $this->check($rc, $serr, 'swe_get_ayanamsa_ex_ut');

        return $d->cdata;
    }

    public function setTopo(float $lon, float $lat, float $alt): void
    {
        $this->ffi->swe_set_topo($lon, $lat, $alt);
    }

    // ---------- Houses ----------

    /** House position (1.0 – 12.999…, or 1 – 36.999… for Gauquelin) of a point given as ecliptic lon/lat. */
    public function housePos(float $armc, float $geoLat, float $eps, string $system, float $lon, float $lat): float
    {
        $xpin = $this->ffi->new('double[2]');
        $xpin[0] = $lon;
        $xpin[1] = $lat;
        $serr = $this->charBuffer();
        $pos = $this->ffi->swe_house_pos($armc, $geoLat, $eps, ord($system), $xpin, $serr);
        // swe_house_pos reports failure by returning 0 (a valid position is >= 1). Its message is
        // also set alongside a valid position, as a warning: "using simplified algorithm for
        // system L/Q", Koch's "doubtful result in circumpolar area", Gauquelin's "Otto Ludwig
        // procedure within circumpolar regions".
        if ($pos < 1.0) {
            $msg = trim(FFI::string($serr));
            throw new HousePositionFailedException("swe_house_pos({$system}): ".($msg !== '' ? $msg : 'failed'));
        }

        return $pos;
    }

    // ---------- Horizon, phenomena, nodes ----------

    /**
     * @param  int  $mode  SE_ECL2HOR or SE_EQU2HOR
     * @param  array{0: float, 1: float, 2: float}  $geo  lon, lat, altitude (m)
     * @param  array{0: float, 1: float, 2: float}  $in  lon/RA, lat/decl, distance
     * @return array{azimuth: float, trueAltitude: float, apparentAltitude: float}
     */
    public function azalt(float $jdUt, int $mode, array $geo, float $pressure, float $temperature, array $in): array
    {
        $g = $this->doubleArray($geo);
        $x = $this->doubleArray($in);
        $out = $this->ffi->new('double[3]');
        $this->ffi->swe_azalt($jdUt, $mode, $g, $pressure, $temperature, $x, $out);

        return ['azimuth' => $out[0], 'trueAltitude' => $out[1], 'apparentAltitude' => $out[2]];
    }

    /**
     * swe_pheno_ut(): attr[0..4] phase angle, phase, elongation, apparent diameter (degrees),
     * magnitude; flags as the library returns them (the ephemeris actually used).
     *
     * @return array{attr: list<float>, flags: int, warning: ?string}
     */
    public function phenoUt(float $jdUt, int $body, int $flags): array
    {
        $attr = $this->ffi->new('double[20]');
        $serr = $this->charBuffer();
        $rc = $this->ffi->swe_pheno_ut($jdUt, $body, $flags, $attr, $serr);
        $warning = $this->check($rc, $serr, "swe_pheno_ut(body={$body})");

        return ['attr' => $this->doubles($attr, 5), 'flags' => $rc, 'warning' => $warning];
    }

    /**
     * @return array{ascending: list<float>, descending: list<float>, perihelion: list<float>, aphelion: list<float>}
     */
    public function nodApsUt(float $jdUt, int $body, int $flags, int $method): array
    {
        $asc = $this->ffi->new('double[6]');
        $dsc = $this->ffi->new('double[6]');
        $peri = $this->ffi->new('double[6]');
        $aphe = $this->ffi->new('double[6]');
        $serr = $this->charBuffer();
        $rc = $this->ffi->swe_nod_aps_ut($jdUt, $body, $flags, $method, $asc, $dsc, $peri, $aphe, $serr);
        $this->check($rc, $serr, "swe_nod_aps_ut(body={$body})");

        return [
            'ascending' => $this->doubles($asc, 6),
            'descending' => $this->doubles($dsc, 6),
            'perihelion' => $this->doubles($peri, 6),
            'aphelion' => $this->doubles($aphe, 6),
        ];
    }

    /**
     * swe_gauquelin_sector(): the Gauquelin sector position (1 ≤ x < 37) of a body, or of the
     * fixed star $star when it is not empty, at $geopos. $method is imeth 0–5; $pressure (hPa,
     * 0 = from the altitude) and $temperature (°C) refract the rise and set of methods 3 and 5.
     * Null when the body neither rises nor sets near $jdUt (circumpolar, methods 2–5): the
     * library has no sector then. Other library errors throw. The call returns no flags and its
     * non-fatal warnings are dropped: the body's own position call reports an ephemeris fallback.
     *
     * @param  array{0: float, 1: float, 2: float}  $geopos  lon, lat, altitude (m)
     */
    public function gauquelinSector(float $jdUt, int $body, string $star, int $flags, int $method, array $geopos, float $pressure, float $temperature): ?float
    {
        $geo = $this->geo3;
        $geo[0] = $geopos[0];
        $geo[1] = $geopos[1];
        $geo[2] = $geopos[2];
        $sector = $this->d1;
        $sector[0] = 0.0;
        $serr = $this->scratchSerr();
        $rc = $this->ffi->swe_gauquelin_sector($jdUt, $body, $this->starBuffer($star), $flags, $method, $geo, $pressure, $temperature, $sector, $serr);
        if ($rc < 0 && str_starts_with(FFI::string($serr), 'rise or set not found')) {
            return null; // swecl.c: a rise or set search returned -2 (circumpolar)
        }
        $this->check($rc, $serr, $star !== '' ? "swe_gauquelin_sector(star={$star})" : "swe_gauquelin_sector(body={$body})");

        return $sector[0];
    }

    // ---------- Ephemeris time (TT) API ----------
    //
    // The *_et functions, for callers that compute in TT (te = tut + delta T) as swetest does.
    // These wrappers reuse per-instance scratch buffers (allocated once): every call is
    // synchronous and copies its results into PHP values before returning, so nothing is
    // shared across calls and no CData escapes.

    /**
     * swe_calc_pctr(): position of $body as seen from the center of $center (planetocentric).
     *
     * @return array{xx: list<float>, flags: int, warning: ?string}
     */
    public function calcPctr(float $tjdEt, int $body, int $center, int $flags): array
    {
        $serr = $this->scratchSerr();
        $rc = $this->ffi->swe_calc_pctr($tjdEt, $body, $center, $flags, $this->xx6, $serr);
        $warning = $rc < 0 || $serr[0] !== "\0" ? $this->check($rc, $serr, "swe_calc_pctr(body={$body}, center={$center})") : null;

        $xx = $this->xx6;

        return ['xx' => [$xx[0], $xx[1], $xx[2], $xx[3], $xx[4], $xx[5]], 'flags' => $rc, 'warning' => $warning];
    }

    /** swe_time_equ(): equation of time in days (local apparent minus local mean time). */
    public function timeEqu(float $tjdUt): float
    {
        $serr = $this->scratchSerr();
        $rc = $this->ffi->swe_time_equ($tjdUt, FFI::addr($this->d1[0]), $serr);
        $this->check($rc, $serr, 'swe_time_equ');

        return $this->d1[0];
    }

    /**
     * Selects the JPL ephemeris file used with SEFLG_JPLEPH (looked up in the ephe path); a no-op
     * when it is already the library's current one (the call closes every open file).
     */
    public function setJplFile(string $fileName): void
    {
        if (self::$currentJplFile === $fileName) {
            return;
        }
        $this->ffi->swe_set_jpl_file($fileName);
        self::$currentJplFile = $fileName;
        self::$moonSubstitutions = [];
    }

    /**
     * swe_houses_ex2() without throwing on a failed house method: the library then returns
     * Porphyry cusps and rc < 0 (documented behaviour, e.g. Placidus inside the polar circle).
     *
     * @return array{rc: int, error: ?string, cusps: array<int, float>, ascmc: list<float>, cuspSpeeds: array<int, float>, ascmcSpeeds: list<float>}
     *                                                                                                                                               cusps are 1-based (12, or 36 Gauquelin sectors)
     */
    public function housesEx2WithFallback(float $jdUt, int $flags, float $lat, float $lon, string $system): array
    {
        $cusps = $this->ffi->new('double[37]');
        $ascmc = $this->ffi->new('double[10]');
        $cuspSpeed = $this->ffi->new('double[37]');
        $ascmcSpeed = $this->ffi->new('double[10]');
        $serr = $this->scratchSerr();
        $rc = $this->ffi->swe_houses_ex2($jdUt, $flags, $lat, $lon, ord($system), $cusps, $ascmc, $cuspSpeed, $ascmcSpeed, $serr);
        $error = FFI::string($serr);
        $count = $rc >= 0 && strtoupper($system) === 'G' ? 36 : 12;

        $c = [];
        $cs = [];
        for ($i = 1; $i <= $count; $i++) {
            $c[$i] = $cusps[$i];
            $cs[$i] = $cuspSpeed[$i];
        }

        return [
            'rc' => $rc,
            'error' => $error !== '' ? $error : null,
            'cusps' => $c,
            'ascmc' => $this->doubles($ascmc, 10),
            'cuspSpeeds' => $cs,
            'ascmcSpeeds' => $this->doubles($ascmcSpeed, 10),
        ];
    }

    /**
     * swe_houses_ex() for its side effect only: house methods 'I'/'i' (Sunshine) keep the Sun's
     * declination in library state, which swe_house_pos() then reads. Returns the rc.
     */
    public function housesEx(float $jdUt, int $flags, float $lat, float $lon, string $system): int
    {
        $cusps = $this->ffi->new('double[37]');
        $ascmc = $this->ffi->new('double[10]');

        return $this->ffi->swe_houses_ex($jdUt, $flags, $lat, $lon, ord($system), $cusps, $ascmc);
    }

    // ---------- Risings, transits, heliacal events, orbital elements ----------
    //
    // These return the C return code instead of throwing: callers react to each code in their
    // own way (ERR carries serr, -2 means "not found").

    /**
     * swe_rise_trans(): next rise, set or meridian transit after $tjdUt (UT).
     *
     * @param  array{0: float, 1: float, 2: float}  $geopos  lon, lat, altitude (m)
     * @return array{rc: int, time: float, error: string} rc: OK, -2 (circumpolar / not found) or ERR
     */
    public function riseTrans(float $tjdUt, int $body, string $star, int $epheflag, int $rsmi, array $geopos, float $atpress, float $attemp): array
    {
        $geo = $this->geo3;
        $geo[0] = $geopos[0];
        $geo[1] = $geopos[1];
        $geo[2] = $geopos[2];
        $tret = $this->tret10; // documented size: tret[10]
        $tret[0] = 0.0;
        $serr = $this->scratchSerr();
        $rc = $this->ffi->swe_rise_trans($tjdUt, $body, $this->starBuffer($star), $epheflag, $rsmi, $geo, $atpress, $attemp, $tret, $serr);

        return ['rc' => $rc, 'time' => $tret[0], 'error' => FFI::string($serr)];
    }

    /**
     * swe_heliacal_ut(): next heliacal event of $objectName after $tjdUt (UT).
     *
     * The library fills defaults into datm and dobs; they are written back into the caller's
     * arrays, so a sequence of calls sees what the library set (as swetest's static arrays do).
     *
     * @param  array{0: float, 1: float, 2: float}  $geopos  lon, lat, altitude (m)
     * @param  list<float>  $datm  pressure, temperature, humidity, visual range (4 values)
     * @param  list<float>  $dobs  observer age, Snellen ratio, binocular, magnification, aperture, transmission (6)
     * @return array{rc: int, dret: array{0: float, 1: float, 2: float}, error: string}
     *                                                                                  dret: start, optimum and end of visibility (UT)
     */
    public function heliacalUt(float $tjdUt, array $geopos, array &$datm, array &$dobs, string $objectName, int $typeEvent, int $helflag): array
    {
        $geo = $this->geo3;
        $geo[0] = $geopos[0];
        $geo[1] = $geopos[1];
        $geo[2] = $geopos[2];
        $at = $this->datm4;
        for ($i = 0; $i < 4; $i++) {
            $at[$i] = $datm[$i];
        }
        $ob = $this->dobs6;
        for ($i = 0; $i < 6; $i++) {
            $ob[$i] = $dobs[$i];
        }
        $dret = $this->dret50; // documented size: at least 50 doubles
        $dret[0] = $dret[1] = $dret[2] = 0.0;
        $serr = $this->scratchSerr();
        $rc = $this->ffi->swe_heliacal_ut($tjdUt, $geo, $at, $ob, $this->starBuffer($objectName), $typeEvent, $helflag, $dret, $serr);
        $datm = $this->doubles($at, 4);
        $dobs = $this->doubles($ob, 6);

        return ['rc' => $rc, 'dret' => [$dret[0], $dret[1], $dret[2]], 'error' => FFI::string($serr)];
    }

    /**
     * swe_get_orbital_elements(): osculating elements in ephemeris time.
     *
     * @return array{rc: int, elements: list<float>, error: string} elements = dret[0..16]
     */
    public function orbitalElements(float $tjdEt, int $body, int $flags): array
    {
        $dret = $this->dret50; // documented size: 50 doubles
        $serr = $this->scratchSerr();
        $rc = $this->ffi->swe_get_orbital_elements($tjdEt, $body, $flags, $dret, $serr);

        return ['rc' => $rc, 'elements' => $this->doubles($dret, 17), 'error' => FFI::string($serr)];
    }

    // ---------- Crossings ----------
    //
    // The library searches with swe_calc_ut() to 1 mas and returns the crossing in UT. Its error
    // signal is a time before the start (solcross, mooncross, mooncross_node) or ERR (helio_cross);
    // these wrappers throw SwissEphException with its message then. On success serr may hold the
    // last swe_calc_ut() warning (an ephemeris fallback), returned as 'warning'.

    /** @return array{jd: float, warning: ?string} the next time (UT) the Sun reaches $x2cross */
    public function solcrossUt(float $x2cross, float $jdUt, int $flags): array
    {
        $serr = $this->scratchSerr();
        $jd = $this->ffi->swe_solcross_ut($x2cross, $jdUt, $flags, $serr);

        return ['jd' => $jd, 'warning' => $this->check($jd < $jdUt ? -1 : 0, $serr, 'swe_solcross_ut')];
    }

    /** @return array{jd: float, warning: ?string} the next time (UT) the Moon reaches $x2cross */
    public function mooncrossUt(float $x2cross, float $jdUt, int $flags): array
    {
        $serr = $this->scratchSerr();
        $jd = $this->ffi->swe_mooncross_ut($x2cross, $jdUt, $flags, $serr);

        return ['jd' => $jd, 'warning' => $this->check($jd < $jdUt ? -1 : 0, $serr, 'swe_mooncross_ut')];
    }

    /**
     * @return array{jd: float, longitude: float, latitude: float, warning: ?string}
     *                                                                               the next time (UT) the Moon crosses the ecliptic, with its position then
     */
    public function mooncrossNodeUt(float $jdUt, int $flags): array
    {
        $serr = $this->scratchSerr();
        $lon = $this->d1;
        $lat = $this->d1Second;
        $lon[0] = $lat[0] = 0.0;
        $jd = $this->ffi->swe_mooncross_node_ut($jdUt, $flags, $lon, $lat, $serr);
        $warning = $this->check($jd < $jdUt ? -1 : 0, $serr, 'swe_mooncross_node_ut');

        return ['jd' => $jd, 'longitude' => $lon[0], 'latitude' => $lat[0], 'warning' => $warning];
    }

    /**
     * @param  int  $dir  >= 0: the next crossing after $jdUt; < 0: the previous one
     * @return array{jd: float, warning: ?string} the time (UT) $body reaches heliocentric longitude $x2cross
     */
    public function helioCrossUt(int $body, float $x2cross, float $jdUt, int $flags, int $dir): array
    {
        $serr = $this->scratchSerr();
        $jd = $this->d1;
        $jd[0] = 0.0;
        $rc = $this->ffi->swe_helio_cross_ut($body, $x2cross, $jdUt, $flags, $dir, $jd, $serr);
        $warning = $this->check($rc, $serr, 'swe_helio_cross_ut');

        return ['jd' => $jd[0], 'warning' => $warning];
    }

    // ---------- Eclipses and occultations ----------
    //
    // Like the event wrappers above these return the C return code (ERR, 0 = not found, or the
    // eclipse type flags) with serr, and every array the call fills: tret (10), attr (20) and
    // geopos (10), zeroed before each call so nothing of an earlier call shows through. Star
    // names come back as the library rewrote them ("name,nomenclature").

    /** @return array{rc: int, tret: list<float>, error: string} */
    public function solEclipseWhenGlob(float $tjdStart, int $ifl, int $ifltype, int $backward): array
    {
        $serr = $this->scratchSerr();
        $this->clearEclipseBuffers();
        $rc = $this->ffi->swe_sol_eclipse_when_glob($tjdStart, $ifl, $ifltype, $this->eclTret, $backward, $serr);

        return ['rc' => $rc, 'tret' => $this->doubles($this->eclTret, 10), 'error' => FFI::string($serr)];
    }

    /**
     * @param  list<float>  $geopos  lon, lat, altitude (m) [, the rest of a geopos[10] from swe_sol_eclipse_where()]
     * @return array{rc: int, tret: list<float>, attr: list<float>, error: string}
     */
    public function solEclipseWhenLoc(float $tjdStart, int $ifl, array $geopos, int $backward): array
    {
        $serr = $this->scratchSerr();
        $this->clearEclipseBuffers();
        $rc = $this->ffi->swe_sol_eclipse_when_loc($tjdStart, $ifl, $this->geoBuffer($geopos), $this->eclTret, $this->eclAttr, $backward, $serr);

        return ['rc' => $rc, 'tret' => $this->doubles($this->eclTret, 10), 'attr' => $this->doubles($this->eclAttr, 20), 'error' => FFI::string($serr)];
    }

    /** @return array{rc: int, geopos: list<float>, attr: list<float>, error: string} */
    public function solEclipseWhere(float $tjdUt, int $ifl): array
    {
        $serr = $this->scratchSerr();
        $this->clearEclipseBuffers();
        $rc = $this->ffi->swe_sol_eclipse_where($tjdUt, $ifl, $this->eclGeo, $this->eclAttr, $serr);

        return ['rc' => $rc, 'geopos' => $this->doubles($this->eclGeo, 10), 'attr' => $this->doubles($this->eclAttr, 20), 'error' => FFI::string($serr)];
    }

    /** @return array{rc: int, tret: list<float>, error: string} */
    public function lunEclipseWhen(float $tjdStart, int $ifl, int $ifltype, int $backward): array
    {
        $serr = $this->scratchSerr();
        $this->clearEclipseBuffers();
        $rc = $this->ffi->swe_lun_eclipse_when($tjdStart, $ifl, $ifltype, $this->eclTret, $backward, $serr);

        return ['rc' => $rc, 'tret' => $this->doubles($this->eclTret, 10), 'error' => FFI::string($serr)];
    }

    /**
     * @param  list<float>  $geopos  lon, lat, altitude (m)
     * @return array{rc: int, attr: list<float>, error: string}
     */
    public function lunEclipseHow(float $tjdUt, int $ifl, array $geopos): array
    {
        $serr = $this->scratchSerr();
        $this->clearEclipseBuffers();
        $rc = $this->ffi->swe_lun_eclipse_how($tjdUt, $ifl, $this->geoBuffer($geopos), $this->eclAttr, $serr);

        return ['rc' => $rc, 'attr' => $this->doubles($this->eclAttr, 20), 'error' => FFI::string($serr)];
    }

    /** @return array{rc: int, tret: list<float>, error: string, star: string} */
    public function lunOccultWhenGlob(float $tjdStart, int $ipl, string $star, int $ifl, int $ifltype, int $backward): array
    {
        $serr = $this->scratchSerr();
        $this->clearEclipseBuffers();
        $name = $this->starBuffer($star);
        $rc = $this->ffi->swe_lun_occult_when_glob($tjdStart, $ipl, $name, $ifl, $ifltype, $this->eclTret, $backward, $serr);

        return ['rc' => $rc, 'tret' => $this->doubles($this->eclTret, 10), 'error' => FFI::string($serr), 'star' => FFI::string($name)];
    }

    /**
     * @param  list<float>  $geopos  lon, lat, altitude (m) [, the rest of a geopos[10] from swe_lun_occult_where()]
     * @return array{rc: int, tret: list<float>, attr: list<float>, error: string, star: string}
     */
    public function lunOccultWhenLoc(float $tjdStart, int $ipl, string $star, int $ifl, array $geopos, int $backward): array
    {
        $serr = $this->scratchSerr();
        $this->clearEclipseBuffers();
        $name = $this->starBuffer($star);
        $rc = $this->ffi->swe_lun_occult_when_loc($tjdStart, $ipl, $name, $ifl, $this->geoBuffer($geopos), $this->eclTret, $this->eclAttr, $backward, $serr);

        return ['rc' => $rc, 'tret' => $this->doubles($this->eclTret, 10), 'attr' => $this->doubles($this->eclAttr, 20), 'error' => FFI::string($serr), 'star' => FFI::string($name)];
    }

    /** @return array{rc: int, geopos: list<float>, attr: list<float>, error: string, star: string} */
    public function lunOccultWhere(float $tjdUt, int $ipl, string $star, int $ifl): array
    {
        $serr = $this->scratchSerr();
        $this->clearEclipseBuffers();
        $name = $this->starBuffer($star);
        $rc = $this->ffi->swe_lun_occult_where($tjdUt, $ipl, $name, $ifl, $this->eclGeo, $this->eclAttr, $serr);

        return ['rc' => $rc, 'geopos' => $this->doubles($this->eclGeo, 10), 'attr' => $this->doubles($this->eclAttr, 20), 'error' => FFI::string($serr), 'star' => FFI::string($name)];
    }

    // ---------- internals ----------

    private function clearEclipseBuffers(): void
    {
        FFI::memset($this->eclTret, 0, FFI::sizeof($this->eclTret));
        FFI::memset($this->eclAttr, 0, FFI::sizeof($this->eclAttr));
        FFI::memset($this->eclGeo, 0, FFI::sizeof($this->eclGeo));
    }

    /** @param list<float> $geopos up to 10 values; the rest of the buffer is zeroed */
    private function geoBuffer(array $geopos): CData
    {
        $g = $this->eclGeo;
        for ($i = 0; $i < 10; $i++) {
            $g[$i] = $geopos[$i] ?? 0.0;
        }

        return $g;
    }

    /** The shared serr buffer, cleared: not every C function clears it on success. */
    private function scratchSerr(): CData
    {
        $this->serr[0] = "\0";

        return $this->serr;
    }

    /** The shared star name in/out buffer (swe_fixstar rewrites it to "name,nomenclature"). */
    private function starBuffer(string $star): CData
    {
        $len = min(strlen($star), self::STAR_LEN - 1);
        FFI::memset($this->star, 0, self::STAR_LEN);
        FFI::memcpy($this->star, $star, $len);

        return $this->star;
    }

    private function charBuffer(): CData
    {
        return $this->ffi->new('char['.self::SERR_LEN.']');
    }

    /** @return list<float> */
    private function doubles(CData $arr, int $n): array
    {
        $out = [];
        for ($i = 0; $i < $n; $i++) {
            $out[] = $arr[$i];
        }

        return $out;
    }

    /** @param list<float> $values */
    private function doubleArray(array $values): CData
    {
        $arr = $this->ffi->new('double['.max(1, count($values)).']');
        foreach (array_values($values) as $i => $v) {
            $arr[$i] = $v;
        }

        return $arr;
    }

    /** The warning of a swe_calc_ut(), with the Moshier Moon warning its cached answer omits. */
    private function moonSubstitution(float $jdUt, int $body, int $flags, ?string $warning): ?string
    {
        $key = $flags & ~Constants::SEFLG_COORDSYS;
        if (EphemerisCheck::isMoshierMoon($warning)) {
            self::$moonSubstitutions[$body] = [$jdUt, $key, (string) $warning];

            return $warning;
        }
        $memo = self::$moonSubstitutions[$body] ?? null;
        if ($memo === null) {
            return $warning;
        }
        if ($warning === null && $memo[0] === $jdUt && $memo[1] === $key) {
            return $memo[2];
        }
        unset(self::$moonSubstitutions[$body]);

        return $warning;
    }

    /** Throws on rc < 0 (SE ERR); otherwise returns serr as a warning, or null when empty. */
    private function check(int $rc, CData $serr, string $call): ?string
    {
        $msg = FFI::string($serr);
        if ($rc < 0) {
            throw new SwissEphException($msg !== '' ? "{$call}: {$msg}" : "{$call} failed ({$rc})");
        }

        return $msg !== '' ? $msg : null;
    }
}
