<?php

namespace Lodgekit;

use Filament\Contracts\Plugin;
use Filament\Panel;
use Lodgekit\Filament\Pages\PropertySettings;
use Lodgekit\Filament\Resources\GuestResource;
use Lodgekit\Filament\Resources\ReservationResource;
use Lodgekit\Filament\Resources\RoomTypeResource;
use Lodgekit\Filament\Resources\UnitResource;
use UnitEnum;

class LodgekitPlugin implements Plugin
{
    protected string | UnitEnum | null $navigationGroup = null;

    public function getId(): string
    {
        return 'lodgekit';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->pages([
                PropertySettings::class,
            ])
            ->resources([
                RoomTypeResource::class,
                UnitResource::class,
                GuestResource::class,
                ReservationResource::class,
            ]);
    }

    public function boot(Panel $panel): void
    {
        //
    }

    public function navigationGroup(string | UnitEnum | null $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function getNavigationGroup(): string | UnitEnum | null
    {
        return $this->navigationGroup;
    }

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(app(static::class)->getId());

        return $plugin;
    }
}
