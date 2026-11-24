<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\ReservationResource\Pages;

use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Lodgekit\Filament\Resources\ReservationResource;

class ViewReservation extends ViewRecord
{
    protected static string $resource = ReservationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ...ReservationResource::reservationActions(),
            EditAction::make(),
        ];
    }
}
