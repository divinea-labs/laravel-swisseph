<?php

declare(strict_types=1);

namespace DivineaLabs\Swisseph\Native;

/**
 * Swiss Ephemeris constants (SE_*, SEFLG_*), generated from swephexp.h v2.10.04.
 * Names match the C macros so swephprg.md can be followed literally.
 */
final class Constants
{
    public const SE_AUNIT_TO_KM = 149597870.7;

    public const SE_AUNIT_TO_LIGHTYEAR = 1.0 / 63241.07708427;

    public const SE_AUNIT_TO_PARSEC = 1.0 / 206264.8062471;

    public const SE_JUL_CAL = 0;

    public const SE_GREG_CAL = 1;

    public const SE_ECL_NUT = -1;

    public const SE_SUN = 0;

    public const SE_MOON = 1;

    public const SE_MERCURY = 2;

    public const SE_VENUS = 3;

    public const SE_MARS = 4;

    public const SE_JUPITER = 5;

    public const SE_SATURN = 6;

    public const SE_URANUS = 7;

    public const SE_NEPTUNE = 8;

    public const SE_PLUTO = 9;

    public const SE_MEAN_NODE = 10;

    public const SE_TRUE_NODE = 11;

    public const SE_MEAN_APOG = 12;

    public const SE_OSCU_APOG = 13;

    public const SE_EARTH = 14;

    public const SE_CHIRON = 15;

    public const SE_PHOLUS = 16;

    public const SE_CERES = 17;

    public const SE_PALLAS = 18;

    public const SE_JUNO = 19;

    public const SE_VESTA = 20;

    public const SE_INTP_APOG = 21;

    public const SE_INTP_PERG = 22;

    public const SE_NPLANETS = 23;

    public const SE_PLMOON_OFFSET = 9000;

    public const SE_AST_OFFSET = 10000;

    public const SE_VARUNA = 30000;

    public const SE_FICT_OFFSET = 40;

    public const SE_FICT_OFFSET_1 = 39;

    public const SE_FICT_MAX = 999;

    public const SE_NFICT_ELEM = 15;

    public const SE_COMET_OFFSET = 1000;

    public const SE_NALL_NAT_POINTS = 38;

    public const SE_CUPIDO = 40;

    public const SE_HADES = 41;

    public const SE_ZEUS = 42;

    public const SE_KRONOS = 43;

    public const SE_APOLLON = 44;

    public const SE_ADMETOS = 45;

    public const SE_VULKANUS = 46;

    public const SE_POSEIDON = 47;

    public const SE_ISIS = 48;

    public const SE_NIBIRU = 49;

    public const SE_HARRINGTON = 50;

    public const SE_NEPTUNE_LEVERRIER = 51;

    public const SE_NEPTUNE_ADAMS = 52;

    public const SE_PLUTO_LOWELL = 53;

    public const SE_PLUTO_PICKERING = 54;

    public const SE_VULCAN = 55;

    public const SE_WHITE_MOON = 56;

    public const SE_PROSERPINA = 57;

    public const SE_WALDEMATH = 58;

    public const SE_FIXSTAR = -10;

    public const SE_ASC = 0;

    public const SE_MC = 1;

    public const SE_ARMC = 2;

    public const SE_VERTEX = 3;

    public const SE_EQUASC = 4;

    public const SE_COASC1 = 5;

    public const SE_COASC2 = 6;

    public const SE_POLASC = 7;

    public const SE_NASCMC = 8;

    public const SEFLG_JPLEPH = 1;

    public const SEFLG_SWIEPH = 2;

    public const SEFLG_MOSEPH = 4;

    public const SEFLG_HELCTR = 8;

    public const SEFLG_TRUEPOS = 16;

    public const SEFLG_J2000 = 32;

    public const SEFLG_NONUT = 64;

    public const SEFLG_SPEED3 = 128;

    public const SEFLG_SPEED = 256;

    public const SEFLG_NOGDEFL = 512;

    public const SEFLG_NOABERR = 1024;

    public const SEFLG_ASTROMETRIC = 1536;

    public const SEFLG_EQUATORIAL = 2048;

    public const SEFLG_XYZ = 4096;

    public const SEFLG_RADIANS = 8192;

    /** The coordinate-system bits (sweph.c, not swephexp.h): swe_calc()'s cache ignores them. */
    public const SEFLG_COORDSYS = self::SEFLG_EQUATORIAL | self::SEFLG_XYZ | self::SEFLG_RADIANS;

    public const SEFLG_BARYCTR = 16384;

    public const SEFLG_TOPOCTR = 32768;

    public const SEFLG_ORBEL_AA = 32768;

    public const SEFLG_TROPICAL = 0;

    public const SEFLG_SIDEREAL = 65536;

    public const SEFLG_ICRS = 131072;

    public const SEFLG_DPSIDEPS_1980 = 262144;

    public const SEFLG_JPLHOR = 262144;

    public const SEFLG_JPLHOR_APPROX = 524288;

    public const SEFLG_CENTER_BODY = 1048576;

    public const SEFLG_TEST_PLMOON = 2228280;

    public const SE_SIDBITS = 256;

    public const SE_SIDBIT_ECL_T0 = 256;

    public const SE_SIDBIT_SSY_PLANE = 512;

    public const SE_SIDBIT_USER_UT = 1024;

    public const SE_SIDBIT_ECL_DATE = 2048;

    public const SE_SIDBIT_NO_PREC_OFFSET = 4096;

    public const SE_SIDBIT_PREC_ORIG = 8192;

    public const SE_SIDM_FAGAN_BRADLEY = 0;

    public const SE_SIDM_LAHIRI = 1;

    public const SE_SIDM_DELUCE = 2;

    public const SE_SIDM_RAMAN = 3;

    public const SE_SIDM_USHASHASHI = 4;

    public const SE_SIDM_KRISHNAMURTI = 5;

    public const SE_SIDM_DJWHAL_KHUL = 6;

    public const SE_SIDM_YUKTESHWAR = 7;

    public const SE_SIDM_JN_BHASIN = 8;

    public const SE_SIDM_BABYL_KUGLER1 = 9;

    public const SE_SIDM_BABYL_KUGLER2 = 10;

    public const SE_SIDM_BABYL_KUGLER3 = 11;

    public const SE_SIDM_BABYL_HUBER = 12;

    public const SE_SIDM_BABYL_ETPSC = 13;

    public const SE_SIDM_ALDEBARAN_15TAU = 14;

    public const SE_SIDM_HIPPARCHOS = 15;

    public const SE_SIDM_SASSANIAN = 16;

    public const SE_SIDM_GALCENT_0SAG = 17;

    public const SE_SIDM_J2000 = 18;

    public const SE_SIDM_J1900 = 19;

    public const SE_SIDM_B1950 = 20;

    public const SE_SIDM_SURYASIDDHANTA = 21;

    public const SE_SIDM_SURYASIDDHANTA_MSUN = 22;

    public const SE_SIDM_ARYABHATA = 23;

    public const SE_SIDM_ARYABHATA_MSUN = 24;

    public const SE_SIDM_SS_REVATI = 25;

    public const SE_SIDM_SS_CITRA = 26;

    public const SE_SIDM_TRUE_CITRA = 27;

    public const SE_SIDM_TRUE_REVATI = 28;

    public const SE_SIDM_TRUE_PUSHYA = 29;

    public const SE_SIDM_GALCENT_RGILBRAND = 30;

    public const SE_SIDM_GALEQU_IAU1958 = 31;

    public const SE_SIDM_GALEQU_TRUE = 32;

    public const SE_SIDM_GALEQU_MULA = 33;

    public const SE_SIDM_GALALIGN_MARDYKS = 34;

    public const SE_SIDM_TRUE_MULA = 35;

    public const SE_SIDM_GALCENT_MULA_WILHELM = 36;

    public const SE_SIDM_ARYABHATA_522 = 37;

    public const SE_SIDM_BABYL_BRITTON = 38;

    public const SE_SIDM_TRUE_SHEORAN = 39;

    public const SE_SIDM_GALCENT_COCHRANE = 40;

    public const SE_SIDM_GALEQU_FIORENZA = 41;

    public const SE_SIDM_VALENS_MOON = 42;

    public const SE_SIDM_LAHIRI_1940 = 43;

    public const SE_SIDM_LAHIRI_VP285 = 44;

    public const SE_SIDM_KRISHNAMURTI_VP291 = 45;

    public const SE_SIDM_LAHIRI_ICRC = 46;

    public const SE_SIDM_USER = 255;

    public const SE_NSIDM_PREDEF = 47;

    public const SE_NODBIT_MEAN = 1;

    public const SE_NODBIT_OSCU = 2;

    public const SE_NODBIT_OSCU_BAR = 4;

    public const SE_NODBIT_FOPOINT = 256;

    public const SEFLG_DEFAULTEPH = 2;

    public const SE_MAX_STNAME = 256;

    public const SE_ECL_CENTRAL = 1;

    public const SE_ECL_NONCENTRAL = 2;

    public const SE_ECL_TOTAL = 4;

    public const SE_ECL_ANNULAR = 8;

    public const SE_ECL_PARTIAL = 16;

    public const SE_ECL_ANNULAR_TOTAL = 32;

    public const SE_ECL_PENUMBRAL = 64;

    public const SE_ECL_ALLTYPES_SOLAR = 63;

    public const SE_ECL_ALLTYPES_LUNAR = 84;

    public const SE_ECL_VISIBLE = 128;

    public const SE_ECL_MAX_VISIBLE = 256;

    public const SE_ECL_1ST_VISIBLE = 512;

    public const SE_ECL_PARTBEG_VISIBLE = 512;

    public const SE_ECL_2ND_VISIBLE = 1024;

    public const SE_ECL_TOTBEG_VISIBLE = 1024;

    public const SE_ECL_3RD_VISIBLE = 2048;

    public const SE_ECL_TOTEND_VISIBLE = 2048;

    public const SE_ECL_4TH_VISIBLE = 4096;

    public const SE_ECL_PARTEND_VISIBLE = 4096;

    public const SE_ECL_PENUMBBEG_VISIBLE = 8192;

    public const SE_ECL_PENUMBEND_VISIBLE = 16384;

    public const SE_ECL_OCC_BEG_DAYLIGHT = 8192;

    public const SE_ECL_OCC_END_DAYLIGHT = 16384;

    public const SE_ECL_ONE_TRY = 32768;

    public const SE_CALC_RISE = 1;

    public const SE_CALC_SET = 2;

    public const SE_CALC_MTRANSIT = 4;

    public const SE_CALC_ITRANSIT = 8;

    public const SE_BIT_DISC_CENTER = 256;

    public const SE_BIT_DISC_BOTTOM = 8192;

    public const SE_BIT_GEOCTR_NO_ECL_LAT = 128;

    public const SE_BIT_NO_REFRACTION = 512;

    public const SE_BIT_CIVIL_TWILIGHT = 1024;

    public const SE_BIT_NAUTIC_TWILIGHT = 2048;

    public const SE_BIT_ASTRO_TWILIGHT = 4096;

    public const SE_BIT_FIXED_DISC_SIZE = 16384;

    public const SE_BIT_FORCE_SLOW_METHOD = 32768;

    public const SE_BIT_HINDU_RISING = 896;

    public const SE_ECL2HOR = 0;

    public const SE_EQU2HOR = 1;

    public const SE_HOR2ECL = 0;

    public const SE_HOR2EQU = 1;

    public const SE_TRUE_TO_APP = 0;

    public const SE_APP_TO_TRUE = 1;

    public const SE_DE_NUMBER = 441;

    public const SE_SPLIT_DEG_ROUND_SEC = 1;

    public const SE_SPLIT_DEG_ROUND_MIN = 2;

    public const SE_SPLIT_DEG_ROUND_DEG = 4;

    public const SE_SPLIT_DEG_ZODIACAL = 8;

    public const SE_SPLIT_DEG_NAKSHATRA = 1024;

    public const SE_SPLIT_DEG_KEEP_SIGN = 16;

    public const SE_SPLIT_DEG_KEEP_DEG = 32;

    public const SE_HELIACAL_RISING = 1;

    public const SE_HELIACAL_SETTING = 2;

    public const SE_MORNING_FIRST = 1;

    public const SE_EVENING_LAST = 2;

    public const SE_EVENING_FIRST = 3;

    public const SE_MORNING_LAST = 4;

    public const SE_ACRONYCHAL_RISING = 5;

    public const SE_ACRONYCHAL_SETTING = 6;

    public const SE_COSMICAL_SETTING = 6;

    public const SE_HELFLAG_LONG_SEARCH = 128;

    public const SE_HELFLAG_HIGH_PRECISION = 256;

    public const SE_HELFLAG_OPTICAL_PARAMS = 512;

    public const SE_HELFLAG_NO_DETAILS = 1024;

    public const SE_HELFLAG_SEARCH_1_PERIOD = 2048;

    public const SE_HELFLAG_VISLIM_DARK = 4096;

    public const SE_HELFLAG_VISLIM_NOMOON = 8192;

    public const SE_HELFLAG_VISLIM_PHOTOPIC = 16384;

    public const SE_HELFLAG_VISLIM_SCOTOPIC = 32768;

    public const SE_HELFLAG_AV = 65536;

    public const SE_HELFLAG_AVKIND_VR = 65536;

    public const SE_HELFLAG_AVKIND_PTO = 131072;

    public const SE_HELFLAG_AVKIND_MIN7 = 262144;

    public const SE_HELFLAG_AVKIND_MIN9 = 524288;

    public const SE_HELFLAG_AVKIND = 983040;

    public const SE_HELIACAL_LONG_SEARCH = 128;

    public const SE_HELIACAL_HIGH_PRECISION = 256;

    public const SE_HELIACAL_OPTICAL_PARAMS = 512;

    public const SE_HELIACAL_NO_DETAILS = 1024;

    public const SE_HELIACAL_SEARCH_1_PERIOD = 2048;

    public const SE_HELIACAL_VISLIM_DARK = 4096;

    public const SE_HELIACAL_VISLIM_NOMOON = 8192;

    public const SE_HELIACAL_VISLIM_PHOTOPIC = 16384;

    public const SE_HELIACAL_AVKIND_VR = 32768;

    public const SE_HELIACAL_AVKIND_PTO = 65536;

    public const SE_HELIACAL_AVKIND_MIN7 = 131072;

    public const SE_HELIACAL_AVKIND_MIN9 = 262144;

    public const SE_HELIACAL_AVKIND = 983040;

    public const SE_PHOTOPIC_FLAG = 0;

    public const SE_SCOTOPIC_FLAG = 1;

    public const SE_MIXEDOPIC_FLAG = 2;

    public const SE_TIDAL_DE200 = -23.8946;

    public const SE_TIDAL_DE403 = -25.58;

    public const SE_TIDAL_DE404 = -25.58;

    public const SE_TIDAL_DE405 = -25.826;

    public const SE_TIDAL_DE406 = -25.826;

    public const SE_TIDAL_DE421 = -25.85;

    public const SE_TIDAL_DE422 = -25.85;

    public const SE_TIDAL_DE430 = -25.82;

    public const SE_TIDAL_DE431 = -25.8;

    public const SE_TIDAL_DE441 = -25.936;

    public const SE_TIDAL_26 = -26.0;

    public const SE_TIDAL_STEPHENSON_2016 = -25.85;

    public const SE_TIDAL_STEPHENSON_2020 = -25.82;

    public const SE_TIDAL_DEFAULT = -25.936;

    public const SE_TIDAL_AUTOMATIC = 999999;

    public const SE_TIDAL_MOSEPH = -25.58;

    public const SE_TIDAL_SWIEPH = -25.936;

    public const SE_TIDAL_JPLEPH = -25.936;

    public const SE_DELTAT_AUTOMATIC = -1e-10;

    public const SE_MODEL_DELTAT = 0;

    public const SE_MODEL_PREC_LONGTERM = 1;

    public const SE_MODEL_PREC_SHORTTERM = 2;

    public const SE_MODEL_NUT = 3;

    public const SE_MODEL_BIAS = 4;

    public const SE_MODEL_JPLHOR_MODE = 5;

    public const SE_MODEL_JPLHORA_MODE = 6;

    public const SE_MODEL_SIDT = 7;
}
