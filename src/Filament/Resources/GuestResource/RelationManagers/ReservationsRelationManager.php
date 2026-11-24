<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\GuestResource\RelationManagers;

use Carbon\CarbonInterface;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Filament\Resources\ReservationResource;
use Lodgekit\Models\Reservation;
use Lodgekit\Support\Money;

/**
 * The guest's reservations, newest first, each linking to the reservation page.
 */
class ReservationsRelationManager extends RelationManager
{
    protected static string $relationship = 'reservations';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('lodgekit::guest.reservations.title');
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('unit'))
            ->defaultSort('arrival_date', 'desc')
            ->recordUrl(fn (Reservation $record): string => ReservationResource::getUrl('view', ['record' => $record]))
            ->emptyStateHeading(__('lodgekit::guest.reservations.empty'))
            ->columns([
                TextColumn::make('reference')
                    ->label(__('lodgekit::reservation.fields.reference')),
                TextColumn::make('unit.name')
                    ->label(__('lodgekit::reservation.fields.unit')),
                TextColumn::make('arrival_date')
                    ->label(__('lodgekit::reservation.fields.arrival_date'))
                    ->formatStateUsing(fn (?CarbonInterface $state): ?string => ReservationResource::formatDate($state))
                    ->sortable(),
                TextColumn::make('departure_date')
                    ->label(__('lodgekit::reservation.fields.departure_date'))
                    ->formatStateUsing(fn (?CarbonInterface $state): ?string => ReservationResource::formatDate($state))
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('lodgekit::reservation.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (ReservationStatus $state): string => ReservationResource::statusLabel($state))
                    ->color(fn (ReservationStatus $state): string => ReservationResource::statusColor($state)),
                TextColumn::make('total')
                    ->label(__('lodgekit::reservation.fields.total'))
                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
            ]);
    }
}
