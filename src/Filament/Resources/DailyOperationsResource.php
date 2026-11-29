<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources;

use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\ActionGroup;
use Filament\Navigation\NavigationItem;
use Filament\Resources\Pages\PageRegistration;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Lodgekit\Enums\DailyOperationsView;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Filament\Resources\DailyOperationsResource\Pages\ListDailyOperations;
use Lodgekit\Http\Middleware\EnsurePropertyIsConfigured;
use Lodgekit\Lodgekit;
use Lodgekit\LodgekitPlugin;
use Lodgekit\ModelMap;
use Lodgekit\Models\Reservation;
use Lodgekit\Support\Reference;
use LogicException;
use UnitEnum;

/**
 * Arrivals, In-house and Departures (GLOSSARY.md): one configurable resource (Filament 5) registered
 * once per view, so each view has its own route, navigation item, label and query.
 */
class DailyOperationsResource extends Resource
{
    protected static ?string $configurationClass = DailyOperationsConfiguration::class;

    protected static string | array $routeMiddleware = [
        EnsurePropertyIsConfigured::class,
    ];

    // Labels are set by staff or the host, so they are shown as they are written
    protected static bool $hasTitleCaseModelLabel = false;

    /**
     * @return class-string<Reservation>
     */
    public static function getModel(): string
    {
        /** @var class-string<Reservation> */
        return ModelMap::resolve('reservation');
    }

    /**
     * The view of the configuration the resource is being used through.
     */
    public static function view(): DailyOperationsView
    {
        $configuration = static::getConfiguration();

        if (! $configuration instanceof DailyOperationsConfiguration) {
            throw new LogicException(static::class . ' must be used through one of its configurations, such as ' . static::class . '::make(\'arrivals\').');
        }

        return $configuration->view();
    }

    public static function getNavigationGroup(): string | UnitEnum | null
    {
        return LodgekitPlugin::get()->getNavigationGroup();
    }

    public static function getNavigationIcon(): string | BackedEnum | null
    {
        return match (static::view()) {
            DailyOperationsView::Arrivals => Heroicon::OutlinedArrowRightEndOnRectangle,
            DailyOperationsView::InHouse => Heroicon::OutlinedHome,
            DailyOperationsView::Departures => Heroicon::OutlinedArrowLeftStartOnRectangle,
        };
    }

    public static function getNavigationLabel(): string
    {
        return static::label();
    }

    /**
     * Deliberately the same as the plural label: a view has no single-record pages, so there is no singular to show.
     */
    public static function getModelLabel(): string
    {
        return static::label();
    }

    public static function getPluralModelLabel(): string
    {
        return static::label();
    }

    public static function getRecordTitleAttribute(): ?string
    {
        return 'reference';
    }

    /**
     * The views list reservations; creating and deleting them is for the reservations resource.
     *
     * Overrides the responses, not `canCreate()` and `canDeleteAny()`: Filament's actions ask for the response, and
     * the `can*()` methods derive from it.
     */
    public static function getCreateAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    public static function getDeleteAnyAuthorizationResponse(): Response
    {
        return Response::deny();
    }

    /**
     * Every view shares the resource class, so each navigation item needs a key of its own.
     */
    public static function getNavigationItems(): array
    {
        return array_map(
            fn (NavigationItem $item): NavigationItem => $item->key(static::class . '.' . static::view()->value),
            parent::getNavigationItems(),
        );
    }

    /**
     * Today comes from the property, so it is the property's time zone that decides who is due.
     *
     * @return Builder<Reservation>
     */
    public static function getEloquentQuery(): Builder
    {
        /** @var Builder<Reservation> $query */
        $query = parent::getEloquentQuery();

        return static::view()->scope($query, Lodgekit::property()->today());
    }

    public static function table(Table $table): Table
    {
        $view = static::view();
        $today = Lodgekit::property()->today();

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['guest', 'unit.roomType']))
            ->defaultSort($view === DailyOperationsView::Departures ? 'departure_date' : 'arrival_date')
            ->columns([
                TextColumn::make('reference')
                    ->label(__('lodgekit::reservation.fields.reference'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where('reference', 'like', '%' . Reference::normalize($search) . '%'))
                    ->copyable(),
                TextColumn::make('guest.name')
                    ->label(__('lodgekit::reservation.fields.guest'))
                    ->searchable(),
                TextColumn::make('unit.name')
                    ->label(__('lodgekit::reservation.fields.unit')),
                TextColumn::make('unit.roomType.name')
                    ->label(__('lodgekit::reservation.fields.room_type')),
                TextColumn::make('arrival_date')
                    ->label(__('lodgekit::reservation.fields.arrival_date'))
                    ->formatStateUsing(fn (?CarbonInterface $state): ?string => ReservationResource::formatDate($state))
                    ->sortable(),
                TextColumn::make('departure_date')
                    ->label(__('lodgekit::reservation.fields.departure_date'))
                    ->formatStateUsing(fn (?CarbonInterface $state): ?string => ReservationResource::formatDate($state))
                    ->sortable(),
                TextColumn::make('status')
                    ->label(__('lodgekit::reservation.fields.status'))
                    ->badge()
                    ->formatStateUsing(fn (ReservationStatus $state): string => ReservationResource::statusLabel($state))
                    ->color(fn (ReservationStatus $state): string => ReservationResource::statusColor($state)),
                ...($view->tracksOverdue() ? [
                    TextColumn::make('overdue')
                        ->label(__('lodgekit::daily_operations.columns.overdue'))
                        // A flag is true or null: Filament renders a badge for any non-blank state, and false is not blank
                        ->state(fn (Reservation $record): ?bool => $view->isOverdue($record, $today) ?: null)
                        ->badge()
                        ->color('danger')
                        ->formatStateUsing(fn (?bool $state): ?string => $state ? __('lodgekit::daily_operations.flags.overdue') : null),
                ] : []),
                TextColumn::make('unit_withdrawn')
                    ->label(__('lodgekit::daily_operations.columns.unit'))
                    ->state(fn (Reservation $record): ?bool => $record->unit->isWithdrawn() ?: null)
                    ->badge()
                    ->color('warning')
                    ->formatStateUsing(fn (?bool $state): ?string => $state ? __('lodgekit::unit.status.withdrawn') : null),
            ])
            ->recordUrl(fn (Reservation $record): ?string => ReservationResource::canView($record)
                ? ReservationResource::getUrl('view', ['record' => $record])
                : null)
            ->recordActions([
                ActionGroup::make(ReservationResource::reservationActions())
                    ->label(__('lodgekit::reservation.actions.group')),
            ]);
    }

    /**
     * The label of the view: the one set on the plugin, or the translated default.
     */
    protected static function label(): string
    {
        return LodgekitPlugin::get()->getDailyOperationsLabel(static::view());
    }

    /**
     * @return array<string, PageRegistration>
     */
    public static function getPages(): array
    {
        return [
            'index' => ListDailyOperations::route('/'),
        ];
    }
}
