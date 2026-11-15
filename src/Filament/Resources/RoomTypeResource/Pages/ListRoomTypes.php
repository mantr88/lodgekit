<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\RoomTypeResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Lodgekit\Filament\Resources\RoomTypeResource;

class ListRoomTypes extends ListRecords
{
    protected static string $resource = RoomTypeResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
