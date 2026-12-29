<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources;

use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Lodgekit\Contracts\ReservationPricingSection;
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Exceptions\ReservationActionNotAllowed;
use Lodgekit\Filament\Concerns\HasSentenceCaseLabels;
use Lodgekit\Filament\Resources\ReservationResource\Pages\CreateReservation;
use Lodgekit\Filament\Resources\ReservationResource\Pages\EditReservation;
use Lodgekit\Filament\Resources\ReservationResource\Pages\ListReservations;
use Lodgekit\Filament\Resources\ReservationResource\Pages\ViewReservation;
use Lodgekit\Http\Middleware\EnsurePropertyIsConfigured;
use Lodgekit\Lodgekit;
use Lodgekit\LodgekitPlugin;
use Lodgekit\ModelMap;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationAction;
use Lodgekit\Models\RoomType;
use Lodgekit\Support\Dates;
use Lodgekit\Support\Money;
use Lodgekit\Support\Reference;
use UnitEnum;

class ReservationResource extends Resource
{
    use HasSentenceCaseLabels;

    /**
     * Prefixes the name of every reservation action, so that no name clashes with Filament's own (such as the modal's cancel).
     */
    public const string ACTION_NAME_PREFIX = 'reservation_';

    protected static string | BackedEnum | null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string | array $routeMiddleware = [
        EnsurePropertyIsConfigured::class,
    ];

    /**
     * @return class-string<Reservation>
     */
    public static function getModel(): string
    {
        /** @var class-string<Reservation> */
        return ModelMap::resolve('reservation');
    }

    public static function getNavigationGroup(): string | UnitEnum | null
    {
        return LodgekitPlugin::get()->getNavigationGroup();
    }

    public static function getNavigationLabel(): string
    {
        return __('lodgekit::reservation.navigation_label');
    }

    public static function getModelLabel(): string
    {
        return __('lodgekit::reservation.model_label');
    }

    public static function getPluralModelLabel(): string
    {
        return __('lodgekit::reservation.plural_model_label');
    }

    public static function getRecordTitleAttribute(): ?string
    {
        return 'reference';
    }

    /**
     * Reservations are never deleted, only cancelled (GLOSSARY.md), whatever the host policy says.
     *
     * Overrides the responses, not `canDelete()` and `canDeleteAny()`: Filament's actions ask for the response, and
     * Filament routes only `canCreate()`, `canEdit()` and `canView()` overrides back into it. The `can*()` methods
     * derive from the response (ADR-0007).
     */
    public static function getDeleteAuthorizationResponse(Model $record): Response
    {
        return Response::deny();
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('lodgekit::reservation.sections.guest'))
                    ->schema([
                        TextInput::make('reference')
                            ->label(__('lodgekit::reservation.fields.reference'))
                            ->disabled()
                            ->dehydrated(false)
                            ->visible(fn (?Model $record): bool => static::isSavedReservation($record)),
                        Select::make('guest_id')
                            ->label(__('lodgekit::reservation.fields.guest'))
                            ->relationship('guest', 'name')
                            ->required()
                            ->searchable()
                            ->preload()
                            ->createOptionForm([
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
                            ]),
                        Select::make('status')
                            ->label(__('lodgekit::reservation.fields.status'))
                            ->options(fn (?Model $record): array => static::statusOptions(! static::isSavedReservation($record)))
                            ->default(ReservationStatus::Confirmed->value)
                            ->required()
                            ->selectablePlaceholder(false)
                            ->disabled(fn (?Model $record): bool => static::isSavedReservation($record))
                            ->dehydrated(fn (?Model $record): bool => ! static::isSavedReservation($record)),
                    ])
                    ->columns(2),
                Section::make(__('lodgekit::reservation.sections.stay'))
                    ->schema([
                        Select::make('room_type_id')
                            ->label(__('lodgekit::reservation.fields.room_type'))
                            ->options(fn (): array => static::roomTypeOptions())
                            ->required()
                            ->searchable()
                            ->live()
                            ->dehydrated(false)
                            // The room type is derived from the unit, so no attribute of the reservation fills it.
                            // Filled here and not by the edit page, as the form is also opened in modals.
                            ->afterStateHydrated(function (Select $component, ?Model $record): void {
                                if (static::isSavedReservation($record)) {
                                    $component->state($record->unit->room_type_id);
                                }
                            })
                            ->afterStateUpdated(function (Get $get, Set $set): void {
                                $set('unit_id', null);
                                static::prefillNightlyRate($get, $set);
                            }),
                        DatePicker::make('arrival_date')
                            ->label(__('lodgekit::reservation.fields.arrival_date'))
                            ->required()
                            ->live()
                            ->afterStateUpdated(static::refreshChoices(...)),
                        DatePicker::make('departure_date')
                            ->label(__('lodgekit::reservation.fields.departure_date'))
                            ->required()
                            ->after('arrival_date')
                            ->live()
                            ->afterStateUpdated(static::refreshChoices(...)),
                        TextInput::make('adults')
                            ->label(__('lodgekit::reservation.fields.adults'))
                            ->required()
                            ->integer()
                            ->minValue(1)
                            ->default(1)
                            ->live(onBlur: true)
                            ->afterStateUpdated(static::refreshChoices(...)),
                        TextInput::make('children')
                            ->label(__('lodgekit::reservation.fields.children'))
                            ->required()
                            ->integer()
                            ->minValue(0)
                            ->default(0)
                            ->live(onBlur: true)
                            ->afterStateUpdated(static::refreshChoices(...)),
                        Select::make('unit_id')
                            ->label(__('lodgekit::reservation.fields.unit'))
                            ->options(fn (Get $get, ?Model $record): array => static::freeUnitOptions($get, $record))
                            ->in(static::unitsOfChosenRoomType(...))
                            ->required()
                            ->searchable()
                            // So that a replaced pricing section sees the choice
                            ->live()
                            ->helperText(__('lodgekit::reservation.helpers.unit'))
                            ->noOptionsMessage(__('lodgekit::reservation.helpers.no_free_units')),
                    ])
                    ->columns(2),
                app(ReservationPricingSection::class)->form(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make(__('lodgekit::reservation.sections.guest'))
                    ->schema([
                        TextEntry::make('reference')
                            ->label(__('lodgekit::reservation.fields.reference'))
                            ->copyable(),
                        TextEntry::make('status')
                            ->label(__('lodgekit::reservation.fields.status'))
                            ->badge()
                            ->formatStateUsing(fn (ReservationStatus $state): string => static::statusLabel($state))
                            ->color(fn (ReservationStatus $state): string => static::statusColor($state)),
                        TextEntry::make('guest.name')
                            ->label(__('lodgekit::reservation.fields.guest')),
                    ])
                    ->columns(3),
                Section::make(__('lodgekit::reservation.sections.stay'))
                    ->schema([
                        TextEntry::make('unit.roomType.name')
                            ->label(__('lodgekit::reservation.fields.room_type')),
                        TextEntry::make('unit.name')
                            ->label(__('lodgekit::reservation.fields.unit')),
                        TextEntry::make('arrival_date')
                            ->label(__('lodgekit::reservation.fields.arrival_date'))
                            ->formatStateUsing(fn (?CarbonInterface $state): ?string => static::formatDate($state)),
                        TextEntry::make('departure_date')
                            ->label(__('lodgekit::reservation.fields.departure_date'))
                            ->formatStateUsing(fn (?CarbonInterface $state): ?string => static::formatDate($state)),
                        TextEntry::make('nights')
                            ->label(__('lodgekit::reservation.fields.nights')),
                        TextEntry::make('adults')
                            ->label(__('lodgekit::reservation.fields.adults')),
                        TextEntry::make('children')
                            ->label(__('lodgekit::reservation.fields.children')),
                        TextEntry::make('checked_in_at')
                            ->label(__('lodgekit::reservation.fields.checked_in_at'))
                            ->state(fn (Reservation $record): ?CarbonImmutable => $record->checkedInAt())
                            ->formatStateUsing(fn (CarbonImmutable $state): string => Dates::dateTime($state))
                            ->visible(fn (Reservation $record): bool => $record->checkedInAt() instanceof CarbonImmutable),
                        TextEntry::make('checked_out_at')
                            ->label(__('lodgekit::reservation.fields.checked_out_at'))
                            ->state(fn (Reservation $record): ?CarbonImmutable => $record->checkedOutAt())
                            ->formatStateUsing(fn (CarbonImmutable $state): string => Dates::dateTime($state))
                            ->visible(fn (Reservation $record): bool => $record->checkedOutAt() instanceof CarbonImmutable),
                    ])
                    ->columns(3),
                app(ReservationPricingSection::class)->infolist(),
                Section::make(__('lodgekit::reservation.sections.history'))
                    ->schema([
                        RepeatableEntry::make('actions')
                            ->label(__('lodgekit::reservation.sections.history'))
                            ->hiddenLabel()
                            ->placeholder(__('lodgekit::reservation.history.empty'))
                            ->schema([
                                TextEntry::make('action')
                                    ->label(__('lodgekit::reservation.history.action'))
                                    ->formatStateUsing(fn (ReservationActionType $state): string => (string) __('lodgekit::reservation.actions.' . $state->value)),
                                TextEntry::make('staff')
                                    ->label(__('lodgekit::reservation.history.staff'))
                                    ->state(fn (ReservationAction $record): ?string => $record->staffName())
                                    ->placeholder(__('lodgekit::reservation.history.outside_panel')),
                                TextEntry::make('performed_at')
                                    ->label(__('lodgekit::reservation.history.performed_at'))
                                    ->state(fn (ReservationAction $record): CarbonImmutable => $record->performedAtInPropertyTimezone())
                                    ->formatStateUsing(fn (CarbonImmutable $state): string => Dates::dateTime($state)),
                            ])
                            ->columns(3),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            // The action history is what tells whether a row's check-out can be undone
            ->modifyQueryUsing(fn (Builder $query): Builder => static::loadPricing($query->with(['guest', 'unit', 'actions'])))
            ->defaultSort('arrival_date', 'desc')
            ->columns([
                TextColumn::make('reference')
                    ->label(__('lodgekit::reservation.fields.reference'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where('reference', 'like', '%' . Reference::normalize($search) . '%'))
                    ->copyable()
                    ->sortable(),
                TextColumn::make('guest.name')
                    ->label(__('lodgekit::reservation.fields.guest'))
                    ->searchable()
                    ->sortable(),
                TextColumn::make('unit.name')
                    ->label(__('lodgekit::reservation.fields.unit'))
                    ->sortable(),
                TextColumn::make('arrival_date')
                    ->label(__('lodgekit::reservation.fields.arrival_date'))
                    ->formatStateUsing(fn (?CarbonInterface $state): ?string => static::formatDate($state))
                    ->sortable(),
                TextColumn::make('departure_date')
                    ->label(__('lodgekit::reservation.fields.departure_date'))
                    ->formatStateUsing(fn (?CarbonInterface $state): ?string => static::formatDate($state))
                    ->sortable(),
                TextColumn::make('nights')
                    ->label(__('lodgekit::reservation.fields.nights')),
                TextColumn::make('status')
                    ->label(__('lodgekit::reservation.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (ReservationStatus $state): string => static::statusLabel($state))
                    ->color(fn (ReservationStatus $state): string => static::statusColor($state))
                    ->sortable(),
                TextColumn::make('total')
                    ->label(__('lodgekit::reservation.fields.total'))
                    ->formatStateUsing(fn (int $state): string => Money::format($state)),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('lodgekit::reservation.filters.status'))
                    ->options(fn (): array => static::statusOptions(false))
                    ->multiple(),
                Filter::make('dates')
                    ->label(__('lodgekit::reservation.filters.dates'))
                    ->schema([
                        DatePicker::make('from')
                            ->label(__('lodgekit::reservation.filters.from')),
                        DatePicker::make('until')
                            ->label(__('lodgekit::reservation.filters.until')),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        // A stay is within the range when any of its nights is: it ends after "from" and starts by "until".
                        ->when($data['from'] ?? null, fn (Builder $query, string $from): Builder => $query->whereDate('departure_date', '>', $from))
                        ->when($data['until'] ?? null, fn (Builder $query, string $until): Builder => $query->whereDate('arrival_date', '<=', $until))),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                ActionGroup::make(static::reservationActions())
                    ->label(__('lodgekit::reservation.actions.group')),
            ]);
    }

    /**
     * Lets the pricing contract load what the totals of a list need for all its rows at once, so that the
     * number of queries does not grow with the rows (ADR-0015).
     *
     * @param  Builder<Model>  $query
     * @return Builder<Model>
     */
    public static function loadPricing(Builder $query): Builder
    {
        return $query->afterQuery(function (mixed $records): void {
            // A pluck() on the same query also ends here, with values instead of reservations
            if ($records instanceof Collection && $records->isNotEmpty()) {
                Lodgekit::pricing()->load($records);
            }
        });
    }

    /**
     * One Filament action per reservation action, each shown only while the domain allows it.
     *
     * @return list<Action>
     */
    public static function reservationActions(): array
    {
        return array_map(
            static::reservationAction(...),
            ReservationActionType::cases(),
        );
    }

    protected static function reservationAction(ReservationActionType $type): Action
    {
        return Action::make(static::ACTION_NAME_PREFIX . $type->value)
            ->label(__('lodgekit::reservation.actions.' . $type->value))
            ->icon(match ($type) {
                ReservationActionType::Confirm => Heroicon::OutlinedCheckCircle,
                ReservationActionType::CheckIn => Heroicon::OutlinedArrowRightEndOnRectangle,
                ReservationActionType::CheckOut => Heroicon::OutlinedArrowLeftStartOnRectangle,
                ReservationActionType::Cancel => Heroicon::OutlinedXCircle,
                ReservationActionType::MarkNoShow => Heroicon::OutlinedUserMinus,
                ReservationActionType::Reopen => Heroicon::OutlinedArrowPath,
                ReservationActionType::UndoCheckOut => Heroicon::OutlinedArrowUturnLeft,
            })
            ->color(match ($type) {
                ReservationActionType::Cancel, ReservationActionType::MarkNoShow => 'danger',
                ReservationActionType::Reopen, ReservationActionType::UndoCheckOut => 'gray',
                default => 'primary',
            })
            ->requiresConfirmation()
            // "Cancel" would otherwise be the name of both the action and the button that dismisses the modal
            ->when(
                in_array($type, [ReservationActionType::Cancel, ReservationActionType::UndoCheckOut], true),
                fn (Action $action): Action => $action
                    ->modalHeading(__('lodgekit::reservation.modals.' . $type->value . '.heading'))
                    ->modalSubmitActionLabel(__('lodgekit::reservation.modals.' . $type->value . '.submit'))
                    ->modalCancelActionLabel(__('lodgekit::reservation.modals.dismiss')),
            )
            // Actions are not authorized automatically: they change the reservation, like Edit does
            ->authorize(fn (Model $record): bool => static::canEdit($record))
            ->visible(fn (Model $record): bool => $record instanceof Reservation && Lodgekit::reservationActions()->can($record, $type))
            ->action(function (Model $record) use ($type): void {
                if (! $record instanceof Reservation) {
                    return;
                }

                $staff = auth()->user();

                try {
                    Lodgekit::performReservationAction($record, $type, $staff instanceof Model ? $staff : null);
                } catch (ReservationActionNotAllowed $exception) {
                    Notification::make()->danger()->title($exception->getMessage())->send();

                    return;
                } catch (ValidationException $exception) {
                    // The title is rendered as HTML, and a refusal names units and room types as staff typed them
                    Notification::make()->danger()->title(e((string) collect($exception->errors())->flatten()->first()))->send();

                    return;
                }

                Notification::make()
                    ->success()
                    ->title(__('lodgekit::reservation.action_done', ['action' => __('lodgekit::reservation.actions.' . $type->value)]))
                    ->send();
            });
    }

    /**
     * Runs a create or edit step and shows the domain's refusals, such as a lost race for a unit,
     * as validation errors on the form fields.
     *
     * The state path is where the form keeps its fields: `data` on the pages of this resource,
     * `mountedActions.{$action->getNestingIndex()}.data` in the modal of an action.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     *
     * @throws ValidationException
     */
    public static function withFormErrors(Closure $callback, string $statePath = 'data'): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            $messages = [];

            foreach ($exception->errors() as $field => $fieldMessages) {
                $messages[$statePath . '.' . $field] = $fieldMessages;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(bool $onlyCreatable): array
    {
        $options = [];

        foreach (ReservationStatus::cases() as $status) {
            if ($onlyCreatable && ! in_array($status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true)) {
                continue;
            }

            $options[$status->value] = static::statusLabel($status);
        }

        return $options;
    }

    public static function statusLabel(ReservationStatus $status): string
    {
        return (string) __('lodgekit::reservation.status.' . $status->value);
    }

    public static function statusColor(ReservationStatus $status): string
    {
        return match ($status) {
            ReservationStatus::Pending => 'warning',
            ReservationStatus::Confirmed => 'success',
            ReservationStatus::CheckedIn => 'info',
            ReservationStatus::CheckedOut => 'gray',
            ReservationStatus::Cancelled, ReservationStatus::NoShow => 'danger',
        };
    }

    /**
     * Whether the form is about a reservation that exists, rather than a new one. Not told by the operation: a modal
     * builds it from the names of all mounted actions, so it can be neither "create" nor "edit" (ADR-0008).
     *
     * @phpstan-assert-if-true Reservation $record
     */
    protected static function isSavedReservation(?Model $record): bool
    {
        return $record instanceof Reservation && $record->exists;
    }

    /**
     * @return array<int|string, string>
     */
    protected static function roomTypeOptions(): array
    {
        $model = ModelMap::resolve('room_type');

        return $model::query()->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * The units the guard would accept for the chosen room type, dates and party size, plus, on edit,
     * the reservation's own unit while it stays free for them.
     *
     * @return array<int|string, string>
     */
    protected static function freeUnitOptions(Get $get, ?Model $record): array
    {
        $range = static::chosenRange($get);
        $roomTypeId = $get('room_type_id');

        if ($range === null || blank($roomTypeId)) {
            return [];
        }

        [$arrival, $departure] = $range;
        $adults = (int) $get('adults');
        $children = (int) $get('children');

        $units = Lodgekit::availability()->freeUnits((int) $roomTypeId, $arrival, $departure, $adults, $children);
        $options = $units->pluck('name', 'id')->all();

        if (static::isSavedReservation($record) && (int) $record->unit->room_type_id === (int) $roomTypeId && ! array_key_exists($record->unit_id, $options)) {
            $roomType = $record->unit->roomType;
            $fits = $adults >= 1
                && $adults <= $roomType->max_adults
                && $children >= 0
                && $adults + $children <= $roomType->max_occupancy;

            if ($fits
                && ! Lodgekit::availability()->findConflictingReservation($record->unit, $arrival, $departure, $record) instanceof Reservation
                && Lodgekit::availability()->nightsClaimedWithoutReservation($record->unit, Lodgekit::nightsBetween($arrival, $departure)) === []
            ) {
                $options[$record->unit_id] = $record->unit->name;
            }
        }

        return $options;
    }

    /**
     * The units the unit field accepts on submit: every unit of the chosen room type, not only the free ones.
     *
     * Filament would otherwise check the submitted unit against the free options and answer "The selected unit is
     * invalid" when someone else took it after the form was opened. The overbooking guard then gives the real reason
     * (ADR-0008).
     *
     * @return list<int|string>|null null (Filament's own check against the options) until a room type is chosen
     */
    protected static function unitsOfChosenRoomType(Get $get): ?array
    {
        $roomTypeId = $get('room_type_id');

        if (blank($roomTypeId)) {
            return null;
        }

        $model = ModelMap::resolve('unit');

        return $model::query()->where('room_type_id', $roomTypeId)->pluck('id')->all();
    }

    /**
     * Drops a chosen unit that no longer fits the dates or party size.
     */
    protected static function refreshChoices(Get $get, Set $set, ?Model $record): void
    {
        $unitId = $get('unit_id');

        if (filled($unitId) && ! array_key_exists($unitId, static::freeUnitOptions($get, $record))) {
            $set('unit_id', null);
        }
    }

    /**
     * Prefills the nightly rate with the base price of the room type, as a display value. Not from a quote: an
     * extension may price a stay so that it does not divide evenly by its nights (ADR-0015).
     */
    protected static function prefillNightlyRate(Get $get, Set $set): void
    {
        $roomTypeId = $get('room_type_id');

        if (blank($roomTypeId)) {
            return;
        }

        $model = ModelMap::resolve('room_type');
        $roomType = $model::query()->find($roomTypeId);

        if (! $roomType instanceof RoomType) {
            return;
        }

        $set('nightly_rate', Money::toDisplay($roomType->base_price));
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}|null
     */
    protected static function chosenRange(Get $get): ?array
    {
        $arrival = $get('arrival_date');
        $departure = $get('departure_date');

        if (blank($arrival) || blank($departure)) {
            return null;
        }

        try {
            $arrivalDate = CarbonImmutable::parse((string) $arrival)->startOfDay();
            $departureDate = CarbonImmutable::parse((string) $departure)->startOfDay();
        } catch (InvalidArgumentException) {
            return null;
        }

        return $departureDate->gt($arrivalDate) ? [$arrivalDate, $departureDate] : null;
    }

    public static function formatDate(?CarbonInterface $date): ?string
    {
        return $date instanceof CarbonInterface ? Dates::date($date) : null;
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListReservations::route('/'),
            'create' => CreateReservation::route('/create'),
            'view' => ViewReservation::route('/{record}'),
            'edit' => EditReservation::route('/{record}/edit'),
        ];
    }
}
