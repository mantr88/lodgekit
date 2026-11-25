<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\DailyOperationsResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Lodgekit\Filament\Resources\DailyOperationsResource;

class ListDailyOperations extends ListRecords
{
    protected static string $resource = DailyOperationsResource::class;
}
