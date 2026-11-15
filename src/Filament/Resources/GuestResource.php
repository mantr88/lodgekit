<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources;

use BackedEnum;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Lodgekit\Filament\Resources\GuestResource\Pages\CreateGuest;
use Lodgekit\Filament\Resources\GuestResource\Pages\EditGuest;
use Lodgekit\Filament\Resources\GuestResource\Pages\ListGuests;
use Lodgekit\Http\Middleware\EnsurePropertyIsConfigured;
use Lodgekit\LodgekitPlugin;
use Lodgekit\ModelMap;
use Lodgekit\Models\Guest;
use UnitEnum;

class GuestResource extends Resource
{
    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string | array $routeMiddleware = [
        EnsurePropertyIsConfigured::class,
    ];

    /**
     * @return class-string<Guest>
     */
    public static function getModel(): string
    {
        /** @var class-string<Guest> */
        return ModelMap::resolve('guest');
    }

    public static function getNavigationGroup(): string | UnitEnum | null
    {
        return LodgekitPlugin::get()->getNavigationGroup();
    }

    public static function getNavigationLabel(): string
    {
        return __('lodgekit::guest.navigation_label');
    }

    public static function getModelLabel(): string
    {
        return __('lodgekit::guest.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('lodgekit::guest.plural_model_label');
    }

    public static function getRecordTitleAttribute(): ?string
    {
        return 'name';
    }

    /**
     * @return list<string>
     */
    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'email', 'phone'];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label(__('lodgekit::guest.fields.name'))
                    ->required()
                    ->maxLength(255),
                TextInput::make('email')
                    ->label(__('lodgekit::guest.fields.email'))
                    ->email()
                    ->maxLength(255),
                TextInput::make('phone')
                    ->label(__('lodgekit::guest.fields.phone'))
                    ->tel()
                    ->maxLength(255),
                Textarea::make('notes')
                    ->label(__('lodgekit::guest.fields.notes'))
                    ->columnSpanFull(),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')
                    ->label(__('lodgekit::guest.fields.name'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label(__('lodgekit::guest.fields.email'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('phone')
                    ->label(__('lodgekit::guest.fields.phone'))
                    ->searchable()
                    ->sortable(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListGuests::route('/'),
            'create' => CreateGuest::route('/create'),
            'edit' => EditGuest::route('/{record}/edit'),
        ];
    }
}
