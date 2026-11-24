<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\UnitResource\Pages;

use Filament\Resources\Pages\EditRecord;
use Lodgekit\Filament\Resources\UnitResource;

class EditUnit extends EditRecord
{
    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            UnitResource::withdrawAction(),
            UnitResource::returnToSaleAction(),
            UnitResource::deleteAction(),
        ];
    }
}
