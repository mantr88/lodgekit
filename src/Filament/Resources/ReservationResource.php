<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources;

use BackedEnum;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Closure;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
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
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Filament\Resources\ReservationResource\Pages\CreateReservation;
use Lodgekit\Filament\Resources\ReservationResource\Pages\EditReservation;
use Lodgekit\Filament\Resources\ReservationResource\Pages\ListReservations;
use Lodgekit\Filament\Resources\ReservationResource\Pages\ViewReservation;
use Lodgekit\Http\Middleware\EnsurePropertyIsConfigured;
use Lodgekit\Lodgekit;
use Lodgekit\LodgekitPlugin;
use Lodgekit\ModelMap;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\RoomType;
use Lodgekit\Support\Money;
use Lodgekit\Support\Reference;
use UnitEnum;

class ReservationResource extends Resource
{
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
     */
    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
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
                            ->visibleOn('edit'),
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
                            ->options(fn (string $operation): array => static::statusOptions($operation === 'create'))
                            ->default(ReservationStatus::Confirmed->value)
                            ->required()
                            ->disabled(fn (string $operation): bool => $operation !== 'create')
                            ->dehydrated(fn (string $operation): bool => $operation === 'create'),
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
                            ->required()
                            ->searchable()
                            ->helperText(__('lodgekit::reservation.helpers.unit'))
                            ->noOptionsMessage(__('lodgekit::reservation.helpers.no_free_units')),
                    ])
                    ->columns(2),
                Section::make(__('lodgekit::reservation.sections.pricing'))
                    ->schema([
                        TextInput::make('nightly_rate')
                            ->label(__('lodgekit::reservation.fields.nightly_rate'))
                            ->required()
                            ->numeric()
                            ->minValue(0)
                            ->prefix(fn (): ?string => Lodgekit::findProperty()?->currency)
                            ->formatStateUsing(fn (int | float | string | null $state): ?string => is_numeric($state) ? Money::toDisplay((int) $state) : $state)
                            ->dehydrateStateUsing(fn ($state): ?int => filled($state) ? Money::toMinor($state) : null),
                    ]),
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
                    ])
                    ->columns(3),
                Section::make(__('lodgekit::reservation.sections.pricing'))
                    ->schema([
                        TextEntry::make('nightly_rate')
                            ->label(__('lodgekit::reservation.fields.nightly_rate'))
                            ->formatStateUsing(fn (int $state): string => Money::format($state)),
                        TextEntry::make('total')
                            ->label(__('lodgekit::reservation.fields.total'))
                            ->formatStateUsing(fn (int $state): string => Money::format($state)),
                    ])
                    ->columns(2),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['guest', 'unit']))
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
            ]);
    }

    /**
     * Runs a create or edit step and shows the domain's refusals, such as a lost race for a unit,
     * as validation errors on the form fields.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     *
     * @throws ValidationException
     */
    public static function withFormErrors(Closure $callback): mixed
    {
        try {
            return $callback();
        } catch (ValidationException $exception) {
            $messages = [];

            foreach ($exception->errors() as $field => $fieldMessages) {
                $messages['data.' . $field] = $fieldMessages;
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
     * @return array<int|string, string>
     */
    protected static function roomTypeOptions(): array
    {
        /** @var class-string<RoomType> $model */
        $model = ModelMap::resolve('room_type');

        /** @var array<int|string, string> */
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

        if ($record instanceof Reservation && (int) $record->unit->room_type_id === (int) $roomTypeId && ! array_key_exists($record->unit_id, $options)) {
            $roomType = $record->unit->roomType;
            $fits = $adults >= 1
                && $adults <= $roomType->max_adults
                && $children >= 0
                && $adults + $children <= $roomType->max_occupancy;

            if ($fits && ! Lodgekit::availability()->findConflictingReservation($record->unit, $arrival, $departure, $record) instanceof Reservation) {
                $options[$record->unit_id] = $record->unit->name;
            }
        }

        return $options;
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
     * Prefills the nightly rate from the quote for the room type (and dates, once chosen), as a display value.
     */
    protected static function prefillNightlyRate(Get $get, Set $set): void
    {
        $roomTypeId = $get('room_type_id');

        if (blank($roomTypeId)) {
            return;
        }

        /** @var class-string<RoomType> $model */
        $model = ModelMap::resolve('room_type');
        $roomType = $model::query()->find($roomTypeId);

        if (! $roomType instanceof RoomType) {
            return;
        }

        $minorUnits = $roomType->base_price;
        $range = static::chosenRange($get);

        if ($range !== null) {
            [$arrival, $departure] = $range;
            $nights = (int) $arrival->diffInDays($departure);
            $minorUnits = intdiv(Lodgekit::quote()->quote($roomType, $arrival, $departure)->minorUnits, $nights);
        }

        $set('nightly_rate', Money::toDisplay($minorUnits));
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

    protected static function formatDate(?CarbonInterface $date): ?string
    {
        return $date?->isoFormat('L');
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
