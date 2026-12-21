<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\ReservationResource\Pages;

use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Lodgekit\Filament\Concerns\ExplainsStaleReservationActions;
use Lodgekit\Filament\Resources\ReservationResource;

class ViewReservation extends ViewRecord
{
    use ExplainsStaleReservationActions;

    protected static string $resource = ReservationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...ReservationResource::reservationActions(),
            EditAction::make(),
        ];
    }
}
