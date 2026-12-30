<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources;

use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Facades\FilamentTimezone;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Lodgekit\Filament\Concerns\HasSentenceCaseLabels;
use Lodgekit\Filament\Resources\GuestResource\Pages\CreateGuest;
use Lodgekit\Filament\Resources\GuestResource\Pages\EditGuest;
use Lodgekit\Filament\Resources\GuestResource\Pages\ListGuests;
use Lodgekit\Filament\Resources\GuestResource\Pages\ViewGuest;
use Lodgekit\Filament\Resources\GuestResource\RelationManagers\ReservationsRelationManager;
use Lodgekit\Http\Middleware\EnsurePropertyIsConfigured;
use Lodgekit\LodgekitPlugin;
use Lodgekit\ModelMap;
use Lodgekit\Models\Guest;
use Lodgekit\Support\Dates;
use UnitEnum;

class GuestResource extends Resource
{
    use HasSentenceCaseLabels;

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
                ViewAction::make(),
                EditAction::make(),
                static::deleteAction(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    static::deleteBulkAction(),
                ]),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextEntry::make('name')
                    ->label(__('lodgekit::guest.fields.name')),
                TextEntry::make('email')
                    ->label(__('lodgekit::guest.fields.email'))
                    ->placeholder('—'),
                TextEntry::make('phone')
                    ->label(__('lodgekit::guest.fields.phone'))
                    ->placeholder('—'),
                TextEntry::make('notes')
                    ->label(__('lodgekit::guest.fields.notes'))
                    ->placeholder('—')
                    ->columnSpanFull(),
                TextEntry::make('anonymised_at')
                    ->label(__('lodgekit::guest.fields.anonymised_at'))
                    ->formatStateUsing(fn (CarbonInterface $state): string => Dates::dateTime($state->avoidMutation()->setTimezone(FilamentTimezone::get())))
                    ->visible(fn (Guest $record): bool => $record->isAnonymised()),
            ]);
    }

    /**
     * An anonymised guest is a placeholder for history and occupancy only: it is never edited back into a real person.
     *
     * Overrides the response, not `canEdit()`: page actions ask for the response, and from Filament 5.8 only the
     * response methods are consulted there. `canEdit()` derives from it (ADR-0007).
     */
    public static function getEditAuthorizationResponse(Model $record): Response
    {
        if ($record instanceof Guest && $record->isAnonymised()) {
            return Response::deny();
        }

        return parent::getEditAuthorizationResponse($record);
    }

    /**
     * Irreversibly erases a guest's personal details on request; their reservations stay (GLOSSARY.md).
     */
    public static function anonymiseAction(): Action
    {
        return Action::make('anonymise')
            ->label(__('lodgekit::guest.actions.anonymise.label'))
            ->icon(Heroicon::OutlinedShieldExclamation)
            ->color('danger')
            ->authorize(fn (Guest $record): bool => static::canEdit($record))
            ->requiresConfirmation()
            ->modalHeading(__('lodgekit::guest.actions.anonymise.heading'))
            ->modalDescription(__('lodgekit::guest.actions.anonymise.description'))
            ->modalSubmitActionLabel(__('lodgekit::guest.actions.anonymise.submit'))
            ->successNotificationTitle(__('lodgekit::guest.actions.anonymise.success'))
            ->successRedirectUrl(fn (Guest $record): string => static::getUrl('view', ['record' => $record]))
            ->action(function (Guest $record, Action $action): void {
                $record->anonymise();

                $action->success();
            });
    }

    /**
     * A guest can be deleted only while no reservation refers to them (GLOSSARY.md).
     */
    public static function deleteAction(): DeleteAction
    {
        return DeleteAction::make()
            ->disabled(fn (Guest $record): bool => $record->reservations()->exists())
            ->tooltip(fn (Guest $record): ?string => $record->reservations()->exists()
                ? __('lodgekit::guest.notifications.cannot_delete_with_reservations')
                : null);
    }

    public static function deleteBulkAction(): DeleteBulkAction
    {
        return DeleteBulkAction::make()
            ->before(function (DeleteBulkAction $action, EloquentCollection $records): void {
                if ($records->contains(fn ($record): bool => $record instanceof Guest && $record->reservations()->exists())) {
                    Notification::make()
                        ->danger()
                        ->title(__('lodgekit::guest.notifications.cannot_delete_with_reservations'))
                        ->send();

                    $action->cancel();
                }
            });
    }

    /**
     * @return array<class-string>
     */
    public static function getRelations(): array
    {
        return [
            ReservationsRelationManager::class,
        ];
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListGuests::route('/'),
            'create' => CreateGuest::route('/create'),
            'view' => ViewGuest::route('/{record}'),
            'edit' => EditGuest::route('/{record}/edit'),
        ];
    }
}
