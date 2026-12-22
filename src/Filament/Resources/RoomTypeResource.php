<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources;

use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Lodgekit\Filament\Concerns\HasSentenceCaseLabels;
use Lodgekit\Filament\Resources\RoomTypeResource\Pages;
use Lodgekit\Http\Middleware\EnsurePropertyIsConfigured;
use Lodgekit\Lodgekit;
use Lodgekit\LodgekitPlugin;
use Lodgekit\ModelMap;
use Lodgekit\Models\RoomType;
use Lodgekit\Support\Money;
use UnitEnum;

class RoomTypeResource extends Resource
{
    use HasSentenceCaseLabels;

    protected static string | array $routeMiddleware = [
        EnsurePropertyIsConfigured::class,
    ];

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedSquare3Stack3d;

    public static function getModel(): string
    {
        /** @var class-string<RoomType> */
        return ModelMap::resolve('room_type');
    }

    public static function getNavigationGroup(): string | UnitEnum | null
    {
        return LodgekitPlugin::get()->getNavigationGroup();
    }

    public static function getNavigationLabel(): string
    {
        return __('lodgekit::room_type.navigation_label');
    }

    public static function getModelLabel(): string
    {
        return __('lodgekit::room_type.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('lodgekit::room_type.plural_model_label');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')
                ->label(__('lodgekit::room_type.fields.name'))
                ->required()
                ->maxLength(255),
            TextInput::make('max_adults')
                ->label(__('lodgekit::room_type.fields.max_adults'))
                ->required()
                ->integer()
                ->minValue(1),
            TextInput::make('max_occupancy')
                ->label(__('lodgekit::room_type.fields.max_occupancy'))
                ->required()
                ->integer()
                ->minValue(1)
                ->fieldComparisonRule('gte', 'max_adults'),
            TextInput::make('base_price')
                ->label(__('lodgekit::room_type.fields.base_price'))
                ->required()
                ->numeric()
                ->minValue(0)
                ->prefix(fn (): ?string => Lodgekit::findProperty()?->currency)
                ->formatStateUsing(fn (?int $state): ?string => $state !== null ? Money::toDisplay($state) : null)
                ->dehydrateStateUsing(fn ($state): ?int => filled($state) ? Money::toMinor($state) : null),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('lodgekit::room_type.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('max_adults')
                    ->label(__('lodgekit::room_type.fields.max_adults'))
                    ->sortable(),
                TextColumn::make('max_occupancy')
                    ->label(__('lodgekit::room_type.fields.max_occupancy'))
                    ->sortable(),
                TextColumn::make('base_price')
                    ->label(__('lodgekit::room_type.fields.base_price'))
                    ->formatStateUsing(fn (?int $state): ?string => $state !== null ? Money::format($state) : null)
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                static::deleteAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    static::deleteBulkAction(),
                ]),
            ]);
    }

    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->disabled(fn (RoomType $record): bool => $record->reservations()->exists())
            ->tooltip(fn (RoomType $record): ?string => $record->reservations()->exists()
                ? __('lodgekit::room_type.notifications.cannot_delete_with_reservations')
                : null)
            ->before(function (DeleteAction $action, RoomType $record): void {
                if ($record->units()->exists()) {
                    Notification::make()
                        ->danger()
                        ->title(__('lodgekit::room_type.notifications.cannot_delete_with_units'))
                        ->send();

                    $action->cancel();
                }
            });
    }

    public static function deleteBulkAction(): DeleteBulkAction
    {
        return DeleteBulkAction::make()
            ->before(function (DeleteBulkAction $action, EloquentCollection $records): void {
                if ($records->contains(fn ($record): bool => $record instanceof RoomType && $record->reservations()->exists())) {
                    Notification::make()
                        ->danger()
                        ->title(__('lodgekit::room_type.notifications.cannot_delete_with_reservations'))
                        ->send();

                    $action->cancel();
                }

                if ($records->contains(fn ($record): bool => $record instanceof RoomType && $record->units()->exists())) {
                    Notification::make()
                        ->danger()
                        ->title(__('lodgekit::room_type.notifications.cannot_delete_with_units'))
                        ->send();

                    $action->cancel();
                }
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRoomTypes::route('/'),
            'create' => Pages\CreateRoomType::route('/create'),
            'edit' => Pages\EditRoomType::route('/{record}/edit'),
        ];
    }
}
