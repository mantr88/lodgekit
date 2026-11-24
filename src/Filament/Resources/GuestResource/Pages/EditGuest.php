<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\GuestResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Lodgekit\Filament\Resources\GuestResource;

class EditGuest extends EditRecord
{
    protected static string $resource = GuestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            GuestResource::anonymiseAction(),
            GuestResource::deleteAction(),
        ];
    }
}
