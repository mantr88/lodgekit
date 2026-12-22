<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\GuestResource\Pages;

use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Lodgekit\Filament\Resources\GuestResource;

class ListGuests extends ListRecords
{
    protected static string $resource = GuestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label(__('lodgekit::guest.actions.create.label')),
        ];
    }
}
