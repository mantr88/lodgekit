<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources;

use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Lodgekit\Filament\Concerns\HasSentenceCaseLabels;
use Lodgekit\Filament\Resources\UnitResource\Pages\CreateUnit;
use Lodgekit\Filament\Resources\UnitResource\Pages\EditUnit;
use Lodgekit\Filament\Resources\UnitResource\Pages\ListUnits;
use Lodgekit\Http\Middleware\EnsurePropertyIsConfigured;
use Lodgekit\LodgekitPlugin;
use Lodgekit\ModelMap;
use Lodgekit\Models\Unit;
use UnitEnum;

class UnitResource extends Resource
{
    use HasSentenceCaseLabels;

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedKey;

    protected static string | array $routeMiddleware = [
        EnsurePropertyIsConfigured::class,
    ];

    /**
     * @return class-string<Unit>
     */
    public static function getModel(): string
    {
        /** @var class-string<Unit> */
        return ModelMap::resolve('unit');
    }

    public static function getNavigationGroup(): string | UnitEnum | null
    {
        return LodgekitPlugin::get()->getNavigationGroup();
    }

    public static function getNavigationLabel(): string
    {
        return __('lodgekit::unit.navigation_label');
    }

    public static function getModelLabel(): string
    {
        return __('lodgekit::unit.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('lodgekit::unit.plural_model_label');
    }

    public static function getRecordTitleAttribute(): ?string
    {
        return 'name';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('lodgekit::unit.fields.name'))
                    ->required()
                    ->maxLength(255)
                    ->unique(ignoreRecord: true),
                Select::make('room_type_id')
                    ->label(__('lodgekit::unit.fields.room_type'))
                    ->relationship('roomType', 'name')
                    ->required()
                    ->searchable()
                    ->preload(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // What decides whether a row can be deleted comes with the rows, not by two more queries for each
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withExists(['reservations', 'nights']))
            ->columns([
                TextColumn::make('name')
                    ->label(__('lodgekit::unit.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('roomType.name')
                    ->label(__('lodgekit::unit.fields.room_type'))
                    ->sortable(),
                TextColumn::make('is_withdrawn')
                    ->label(__('lodgekit::unit.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state
                        ? __('lodgekit::unit.status.withdrawn')
                        : __('lodgekit::unit.status.on_sale'))
                    ->color(fn (bool $state): string => $state ? 'warning' : 'success'),
            ])
            ->filters([
                SelectFilter::make('room_type')
                    ->label(__('lodgekit::unit.filters.room_type'))
                    ->relationship('roomType', 'name'),
                TernaryFilter::make('withdrawn')
                    ->label(__('lodgekit::unit.filters.withdrawn'))
                    ->attribute('is_withdrawn')
                    ->placeholder(__('lodgekit::unit.filters.all'))
                    ->trueLabel(__('lodgekit::unit.filters.withdrawn_true'))
                    ->falseLabel(__('lodgekit::unit.filters.withdrawn_false')),
            ])
            ->recordActions([
                EditAction::make(),
                static::withdrawAction(),
                static::returnToSaleAction(),
                static::deleteAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    static::deleteBulkAction(),
                ]),
            ]);
    }

    /**
     * A unit can be deleted only while no reservation refers to it and none of its nights is claimed (GLOSSARY.md).
     */
    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->disabled(fn (Unit $record): bool => static::deletionRefusal($record) !== null)
            ->tooltip(fn (Unit $record): ?string => static::deletionRefusal($record));
    }

    public static function deleteBulkAction(): DeleteBulkAction
    {
        return DeleteBulkAction::make()
            ->before(function (DeleteBulkAction $action, EloquentCollection $records): void {
                foreach ($records as $record) {
                    $refusal = $record instanceof Unit ? static::deletionRefusal($record) : null;

                    if ($refusal === null) {
                        continue;
                    }

                    Notification::make()
                        ->danger()
                        ->title($refusal)
                        ->send();

                    $action->cancel();
                }
            });
    }

    /**
     * The database refuses to delete a unit that rows still point at, so the reason is given before it has to.
     */
    protected static function deletionRefusal(Unit $unit): ?string
    {
        // Loaded by the table; a unit from anywhere else, such as the edit page, is asked here. Read from the raw
        // attributes, as a host in strict mode throws on a missing one.
        $loaded = $unit->getAttributes();

        if ($loaded['reservations_exists'] ?? $unit->reservations()->exists()) {
            return __('lodgekit::unit.notifications.cannot_delete_with_reservations');
        }

        if ($loaded['nights_exists'] ?? $unit->nights()->exists()) {
            return __('lodgekit::unit.notifications.cannot_delete_with_claimed_nights');
        }

        return null;
    }

    public static function withdrawAction(): Action
    {
        return Action::make('withdraw')
            ->label(__('lodgekit::unit.actions.withdraw'))
            ->icon(Heroicon::OutlinedNoSymbol)
            ->color('warning')
            ->requiresConfirmation()
            ->authorize(fn (Model $record): bool => static::can('update', $record))
            ->visible(fn (Unit $record): bool => ! $record->isWithdrawn())
            ->action(fn (Unit $record): Unit => $record->withdraw());
    }

    public static function returnToSaleAction(): Action
    {
        return Action::make('returnToSale')
            ->label(__('lodgekit::unit.actions.return_to_sale'))
            ->icon(Heroicon::OutlinedArrowPath)
            ->color('success')
            ->requiresConfirmation()
            ->authorize(fn (Model $record): bool => static::can('update', $record))
            ->visible(fn (Unit $record): bool => $record->isWithdrawn())
            ->action(fn (Unit $record): Unit => $record->returnToSale());
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListUnits::route('/'),
            'create' => CreateUnit::route('/create'),
            'edit' => EditUnit::route('/{record}/edit'),
        ];
    }
}
