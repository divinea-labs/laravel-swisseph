<?php

namespace DivineaLabs\Swisseph;

use DivineaLabs\Swisseph\Commands\CheckCommand;
use DivineaLabs\Swisseph\Commands\InstallCommand;
use DivineaLabs\Swisseph\Native\Library;
use DivineaLabs\Swisseph\Support\Install\EphemerisCatalog;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class SwissephServiceProvider extends PackageServiceProvider
{
    public function configurePackage(Package $package): void
    {
        /*
         * This class is a Package Service Provider
         *
         * More info: https://github.com/spatie/laravel-package-tools
         */
        $package
            ->name('laravel-swisseph')
            ->hasConfigFile()
            ->hasCommand(CheckCommand::class)
            ->hasCommand(InstallCommand::class);
    }

    public function registeringPackage()
    {
        // The process's library handle; the native services and builders are stateless.
        $this->app->singleton(Library::class);
        $this->app->singleton(EphemerisCatalog::class, fn () => EphemerisCatalog::bundled());

        $this->app->bind(Swisseph::class, fn () => new Swisseph);

        // Alias for easier access
        $this->app->alias(Swisseph::class, 'swisseph');
    }
}
