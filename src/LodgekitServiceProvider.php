<?php

declare(strict_types=1);

namespace Lodgekit;

use Spatie\LaravelPackageTools\Commands\InstallCommand;
use Spatie\LaravelPackageTools\Package;
use Spatie\LaravelPackageTools\PackageServiceProvider;

class LodgekitServiceProvider extends PackageServiceProvider
{
    public static string $name = 'lodgekit';

    public static string $viewNamespace = 'lodgekit';

    public function configurePackage(Package $package): void
    {
        $package->name(static::$name)
            ->hasConfigFile()
            ->hasTranslations()
            ->hasViews(static::$viewNamespace)
            ->hasMigrations($this->getMigrations())
            ->hasInstallCommand(function (InstallCommand $command): void {
                $command
                    ->publishConfigFile()
                    ->publishMigrations()
                    ->askToRunMigrations()
                    ->askToStarRepoOnGitHub('mantr88/lodgekit');
            });
    }

    public function packageRegistered(): void
    {
        $this->app->singleton(Services\AvailabilityService::class);
        $this->app->alias(Services\AvailabilityService::class, AvailabilityService::class);

        $this->app->singleton(Services\QuoteService::class);
        $this->app->alias(Services\QuoteService::class, QuoteService::class);
    }

    /**
     * @return array<string>
     */
    protected function getMigrations(): array
    {
        return [
            'create_properties_table',
            'create_room_types_table',
            'create_units_table',
            'create_guests_table',
        ];
    }
}
