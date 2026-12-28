<?php

declare(strict_types=1);

namespace Lodgekit\Filament;

use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Lodgekit\Contracts\ReservationPricingSection;
use Lodgekit\Lodgekit;
use Lodgekit\Support\Money;

/**
 * The default pricing section: the nightly rate on the form, the nightly rate and the total on the view. An
 * extension may subclass it and override only one of the two.
 */
class NightlyRatePricingSection implements ReservationPricingSection
{
    public function form(): Component
    {
        return Section::make(__('lodgekit::reservation.sections.pricing'))
            ->schema([
                TextInput::make('nightly_rate')
                    ->label(__('lodgekit::reservation.fields.nightly_rate'))
                    ->required()
                    ->numeric()
                    ->minValue(0)
                    ->prefix(fn (): ?string => Lodgekit::findProperty()?->currency)
                    ->formatStateUsing(fn (int | float | string | null $state): ?string => is_numeric($state) ? Money::toDisplay((int) $state) : $state)
                    ->dehydrateStateUsing(fn ($state): ?int => filled($state) ? Money::toMinor($state) : null),
            ]);
    }

    public function infolist(): Component
    {
        return Section::make(__('lodgekit::reservation.sections.pricing'))
            ->schema([
                TextEntry::make('nightly_rate')
                    ->label(__('lodgekit::reservation.fields.nightly_rate'))
                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
                TextEntry::make('total')
                    ->label(__('lodgekit::reservation.fields.total'))
                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
            ])
            ->columns(2);
    }
}
