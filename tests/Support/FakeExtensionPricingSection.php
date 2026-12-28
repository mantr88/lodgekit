<?php

namespace Lodgekit\Tests\Support;

use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Database\Eloquent\Model;
use Lodgekit\Contracts\ReservationPricingSection;
use Lodgekit\Models\Reservation;

/**
 * The pricing section of a small extension: a promo code, a summary of the stay being priced, and on a
 * changed departure date a question staff must answer before saving.
 */
class FakeExtensionPricingSection implements ReservationPricingSection
{
    /**
     * Binds the section in place of the default one, as the service provider of an extension would.
     */
    public static function install(): void
    {
        app()->singleton(ReservationPricingSection::class, self::class);
    }

    public function form(): Component
    {
        return Section::make('Extension pricing')
            ->schema([
                TextInput::make('promo_code')
                    ->afterStateHydrated(function (TextInput $component, ?Model $record): void {
                        if ($record instanceof Reservation) {
                            $component->state('STORED-' . $record->id);
                        }
                    }),
                TextEntry::make('stay_summary')
                    ->state(fn (Get $get): string => sprintf(
                        'Pricing room type [%s], unit [%s], %s to %s, party %s+%s',
                        $get('room_type_id'),
                        $get('unit_id'),
                        substr((string) $get('arrival_date'), 0, 10),
                        substr((string) $get('departure_date'), 0, 10),
                        $get('adults'),
                        $get('children'),
                    )),
                Radio::make('price_decision')
                    ->options(['keep' => 'Keep the agreed price', 'reprice' => 'Price again'])
                    ->required()
                    ->visible(fn (Get $get, ?Model $record): bool => $record instanceof Reservation
                        && substr((string) $get('departure_date'), 0, 10) !== $record->departure_date->toDateString()),
            ]);
    }

    public function infolist(): Component
    {
        return Section::make('Extension pricing')
            ->schema([
                TextEntry::make('breakdown')
                    ->state(fn (Reservation $record): string => 'Breakdown of ' . $record->reference),
            ]);
    }
}
