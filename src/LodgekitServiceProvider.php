<?php

declare(strict_types=1);

namespace Lodgekit;

use Lodgekit\Console\DemoDataCommand;
use Lodgekit\Console\InstallCommand;
use Lodgekit\Contracts\ReservationPricing;
use Lodgekit\Contracts\ReservationPricingSection;
use Lodgekit\Filament\NightlyRatePricingSection;
use Lodgekit\Support\CurrentProperty;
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
            ->hasCommand(DemoDataCommand::class);

        // Spatie's hasInstallCommand() always builds its own class, so the command is registered here instead.
        $package->consoleCommands[] = (new InstallCommand($package))
            ->publishConfigFile()
            ->publishMigrations()
            ->askToRunMigrations()
            ->askToStarRepoOnGitHub('mantr88/lodgekit');
    }

    public function packageRegistered(): void
    {
        $this->app->scoped(CurrentProperty::class);
        $this->app->singleton(AvailabilityService::class);
        $this->app->singleton(QuoteService::class);
        $this->app->singleton(ReservationActionService::class);
        // Only if unbound: an extension's service provider may have registered before this one
        $this->app->singletonIf(ReservationPricing::class, NightlyRatePricing::class);
        $this->app->singletonIf(ReservationPricingSection::class, NightlyRatePricingSection::class);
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
            'create_reservations_table',
            'create_reservation_nights_table',
            'create_reservation_actions_table',
        ];
    }
}
