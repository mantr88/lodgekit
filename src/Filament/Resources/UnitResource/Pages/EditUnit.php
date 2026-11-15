<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\UnitResource\Pages;

use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;
use Lodgekit\Filament\Resources\UnitResource;
use Lodgekit\Models\Unit;

class EditUnit extends EditRecord
{
    protected static string $resource = UnitResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('withdraw')
                ->label(__('lodgekit::unit.actions.withdraw'))
                ->icon(Heroicon::OutlinedNoSymbol)
                ->color('warning')
                ->requiresConfirmation()
                ->visible(fn (Unit $record): bool => ! $record->isWithdrawn())
                ->action(fn (Unit $record): Unit => $record->withdraw()),
            Action::make('returnToSale')
                ->label(__('lodgekit::unit.actions.return_to_sale'))
                ->icon(Heroicon::OutlinedArrowPath)
                ->color('success')
                ->requiresConfirmation()
                ->visible(fn (Unit $record): bool => $record->isWithdrawn())
                ->action(fn (Unit $record): Unit => $record->returnToSale()),
            DeleteAction::make(),
        ];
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
