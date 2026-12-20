<?php

// config for DivineaLabs/Swisseph

return [
    /*
    |--------------------------------------------------------------------------
    | Path to libswe.so
    |
    | null = use the library preloaded by native/preload.php (opcache.preload).
    | Build it with vendor/divinea-labs/laravel-swisseph/native/build.sh.
    |--------------------------------------------------------------------------
    */
    'library' => env('SWISSEPH_LIBRARY'),

    /*
    |--------------------------------------------------------------------------
    | Ephemeris fallback
    |
    | When a .se1 file is missing the library silently falls back to the less
    | precise Moshier ephemeris. 'log' writes a warning, 'throw' raises; any
    | other value throws InvalidArgumentException.
    |--------------------------------------------------------------------------
    */
    'on_ephemeris_fallback' => env('SWISSEPH_ON_FALLBACK', 'log'),

    /*
    |--------------------------------------------------------------------------
    | Path to ephemeris directory
    |--------------------------------------------------------------------------
    */
    'ephemeris_dir' => env('SWISSEPH_EPHEMERIS_DIR', base_path('swisseph/ephe')),

    /*
    |--------------------------------------------------------------------------
    | Ephemeris
    |
    | swiss   – the Swiss Ephemeris .se1 files in ephemeris_dir (default)
    | jpl     – a JPL DE file in ephemeris_dir
    | moshier – the built-in analytical ephemeris (no files, less precise)
    |--------------------------------------------------------------------------
    */
    'ephemeris' => env('SWISSEPH_EPHEMERIS', 'swiss'),

    /*
    |--------------------------------------------------------------------------
    | JPL ephemeris file
    |
    | The DE file looked up in ephemeris_dir when ephemeris is 'jpl' (files are
    | 100 MB and more). A missing file makes the library fall back to the Swiss
    | ephemeris; see on_ephemeris_fallback.
    |--------------------------------------------------------------------------
    */
    'jpl_file' => env('SWISSEPH_JPL_FILE', 'de441.eph'),

    /*
    |--------------------------------------------------------------------------
    | Calculation options
    |
    | All false by default: apparent positions (light time, aberration, light
    | deflection and nutation applied), ecliptic of date. Set true_positions
    | and no_nutation to get the 0.x results (it always passed -true -nonut).
    |--------------------------------------------------------------------------
    */
    'calculation' => [
        'true_positions' => filter_var(env('SWISSEPH_TRUE_POSITIONS', false), FILTER_VALIDATE_BOOLEAN),
        // 'nonut' is the 0.x value of this variable
        'no_nutation' => env('SWISSEPH_NO_NUTATION') === 'nonut'
            || filter_var(env('SWISSEPH_NO_NUTATION', false), FILTER_VALIDATE_BOOLEAN),
        'j2000' => filter_var(env('SWISSEPH_J2000', false), FILTER_VALIDATE_BOOLEAN),
        'icrs' => filter_var(env('SWISSEPH_ICRS', false), FILTER_VALIDATE_BOOLEAN),
        'no_aberration' => filter_var(env('SWISSEPH_NO_ABERRATION', false), FILTER_VALIDATE_BOOLEAN),
        'no_deflection' => filter_var(env('SWISSEPH_NO_DEFLECTION', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Default house system: the one-letter HouseSystems value (or a HouseSystems
    | case). An unknown letter throws InvalidArgumentException when houses()
    | is called without a system.
    |
    | Example in .env:
    |   SWISSEPH_HOUSESYSTEM=P
    |--------------------------------------------------------------------------
    */
    'default_house_system' => env('SWISSEPH_HOUSESYSTEM', 'P'),

    /*
     * |--------------------------------------------------------------------------
     * | Timeout of one calculation in seconds (0 = no limit). Exceeding it
     * | throws CalculationTimedOutException; it is checked between library
     * | calls, so a calculation can stop up to one call late.
     * |--------------------------------------------------------------------------
     */
    'timeout' => env('SWISSEPH_TIMEOUT', 10),
];
