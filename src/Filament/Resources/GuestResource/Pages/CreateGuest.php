<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\GuestResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Lodgekit\Filament\Resources\GuestResource;

class CreateGuest extends CreateRecord
{
    protected static string $resource = GuestResource::class;
}
