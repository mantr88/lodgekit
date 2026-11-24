<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\GuestResource\Pages;

use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;
use Lodgekit\Filament\Resources\GuestResource;

class ViewGuest extends ViewRecord
{
    protected static string $resource = GuestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            EditAction::make(),
            GuestResource::anonymiseAction(),
        ];
    }
}
