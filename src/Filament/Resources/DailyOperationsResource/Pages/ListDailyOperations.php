<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\DailyOperationsResource\Pages;

use Filament\Resources\Pages\ListRecords;
use Lodgekit\Filament\Concerns\ExplainsStaleReservationActions;
use Lodgekit\Filament\Resources\DailyOperationsResource;

class ListDailyOperations extends ListRecords
{
    use ExplainsStaleReservationActions;

    protected static string $resource = DailyOperationsResource::class;
}
