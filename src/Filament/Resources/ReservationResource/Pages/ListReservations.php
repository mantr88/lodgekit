<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\ReservationResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Lodgekit\Filament\Concerns\ExplainsStaleReservationActions;
use Lodgekit\Filament\Resources\ReservationResource;

class ListReservations extends ListRecords
{
    use ExplainsStaleReservationActions;

    protected static string $resource = ReservationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
