<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\UnitResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Lodgekit\Filament\Resources\UnitResource;

class ListUnits extends ListRecords
{
    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    public function parseTableFilterName(string $name): string
    {
        if ($name === 'is_withdrawn') {
            return 'withdrawn';
        }

        if ($name === 'room_type_id') {
            return 'room_type';
        }

        return parent::parseTableFilterName($name);
    }

    /**
     * @param  string | array<string | array<string, mixed>>  $actions
     */
    public function getAction(string | array $actions, bool $isMounting = true): ?Action
    {
        if ($actions === 'return_to_sale') {
            $actions = 'returnToSale';
        }

        return parent::getAction($actions, $isMounting);
    }
}
