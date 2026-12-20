<?php

namespace DivineaLabs\Swisseph\Tests;

use DivineaLabs\Swisseph\Support\Ffi\LoggedFallbacks;
use DivineaLabs\Swisseph\SwissephServiceProvider;
use Orchestra\Testbench\TestCase as Orchestra;
use Spatie\LaravelData\LaravelDataServiceProvider;

class TestCase extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        LoggedFallbacks::flush();
    }

    protected function getPackageProviders($app)
    {
        return [
            SwissephServiceProvider::class,
            LaravelDataServiceProvider::class,
        ];
    }

    public function getEnvironmentSetUp($app)
    {
        config()->set('database.default', 'testing');

        // The ephemeris files of native/build.sh, when present.
        if (is_dir(nativeEpheDir())) {
            config()->set('swisseph.ephemeris_dir', nativeEpheDir());
        }

        // A missing .se1 file must fail loudly with the library's "file not found" message,
        // not as a silent Moshier value a few arcseconds off. Tests of the log/ignore policies
        // and of the shipped default set the policy themselves.
        config()->set('swisseph.on_ephemeris_fallback', 'throw');

        $app['config']->set('data', array_merge([
            'validation_strategy' => 'only_requests',
        ], $app['config']->get('data', [])));
    }
}
