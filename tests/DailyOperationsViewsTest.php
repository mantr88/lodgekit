<?php

use Carbon\CarbonImmutable;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportTesting\Testable;
use Lodgekit\Enums\DailyOperationsView;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Filament\Pages\PropertySettings;
use Lodgekit\Filament\Resources\DailyOperationsResource;
use Lodgekit\Filament\Resources\DailyOperationsResource\Pages\ListDailyOperations;
use Lodgekit\Filament\Resources\ReservationResource;
use Lodgekit\LodgekitPlugin;
use Lodgekit\Models\Property;
use Lodgekit\Models\Reservation;
use Lodgekit\Tests\Support\AllowAllPolicy;
use Lodgekit\Tests\Support\ReadOnlyReservationPolicy;
use Lodgekit\Tests\Support\TestUser;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');

    $this->staff = TestUser::create(['name' => 'John Staff', 'email' => 'john@example.test', 'password' => 'secret']);
    $this->actingAs($this->staff);

    createTestProperty();
    $this->travelTo(CarbonImmutable::parse('2026-06-10 09:00:00', 'Europe/Kyiv'));
});

function dailyView(DailyOperationsView $view): Testable
{
    Filament::setCurrentResourceConfigurationKey($view->value);

    return livewire(ListDailyOperations::class);
}

function dailyStay(ReservationStatus $status, string $arrival, string $departure): Reservation
{
    return Reservation::factory()->status($status)->create([
        'arrival_date' => $arrival,
        'departure_date' => $departure,
    ]);
}

// Authorization

it('denies Filament create and delete actions in every view even when the host policy allows them', function (DailyOperationsView $view) {
    Gate::policy(Reservation::class, AllowAllPolicy::class);

    $page = dailyView($view)->instance();

    expect(DailyOperationsResource::getCreateAuthorizationResponse()->denied())->toBeTrue()
        ->and(DailyOperationsResource::getDeleteAnyAuthorizationResponse()->denied())->toBeTrue()
        ->and($page->getDefaultActionAuthorizationResponse(CreateAction::make())?->denied())->toBeTrue()
        ->and($page->getDefaultActionAuthorizationResponse(DeleteBulkAction::make())?->denied())->toBeTrue();
})->with(DailyOperationsView::cases());

// Registration

it('registers each view as a configuration of one resource in the panel', function () {
    $keys = collect(Filament::getCurrentPanel()->getResourceConfigurations())
        ->filter(fn ($configuration): bool => $configuration->getResource() === DailyOperationsResource::class)
        ->map(fn ($configuration): string => $configuration->getKey())
        ->values()
        ->all();

    expect($keys)->toBe(['arrivals', 'in-house', 'departures']);
});

it('renders every view', function (DailyOperationsView $view) {
    $this->get(DailyOperationsResource::getUrl('index', configuration: $view->value))->assertSuccessful();
})->with(DailyOperationsView::cases());

it('redirects to property settings if the property is not configured', function () {
    Property::query()->delete();

    $this->get(DailyOperationsResource::getUrl('index', configuration: 'arrivals'))
        ->assertRedirect(PropertySettings::getUrl());
});

// Arrivals

it('lists pending and confirmed reservations arriving today or earlier in Arrivals', function () {
    $today = dailyStay(ReservationStatus::Confirmed, '2026-06-10', '2026-06-12');
    $pending = dailyStay(ReservationStatus::Pending, '2026-06-10', '2026-06-12');
    $overdue = dailyStay(ReservationStatus::Confirmed, '2026-06-08', '2026-06-12');
    $tomorrow = dailyStay(ReservationStatus::Confirmed, '2026-06-11', '2026-06-12');
    $checkedIn = dailyStay(ReservationStatus::CheckedIn, '2026-06-09', '2026-06-12');
    $cancelled = dailyStay(ReservationStatus::Cancelled, '2026-06-10', '2026-06-12');
    $noShow = dailyStay(ReservationStatus::NoShow, '2026-06-09', '2026-06-12');

    dailyView(DailyOperationsView::Arrivals)
        ->assertCanSeeTableRecords([$today, $pending, $overdue])
        ->assertCanNotSeeTableRecords([$tomorrow, $checkedIn, $cancelled, $noShow]);
});

it('marks arrivals with an earlier arrival date as overdue', function () {
    $today = dailyStay(ReservationStatus::Confirmed, '2026-06-10', '2026-06-12');
    $overdue = dailyStay(ReservationStatus::Pending, '2026-06-09', '2026-06-12');

    dailyView(DailyOperationsView::Arrivals)
        ->assertTableColumnStateSet('overdue', true, $overdue)
        ->assertTableColumnStateSet('overdue', null, $today);
});

it('renders the overdue badge only on overdue rows', function () {
    dailyStay(ReservationStatus::Confirmed, '2026-06-10', '2026-06-12');
    dailyStay(ReservationStatus::Confirmed, '2026-06-09', '2026-06-12');

    $html = dailyView(DailyOperationsView::Arrivals)->html();

    // Row actions are danger-coloured too, so only count badges
    expect(preg_match_all('/class="fi-badge[^"]*fi-color-danger/', $html))->toBe(1)
        ->and(substr_count($html, '>' . __('lodgekit::daily_operations.flags.overdue') . '</span>'))->toBe(1);
});

// In-house

it('lists every checked-in reservation in In-house, whatever its dates', function () {
    $current = dailyStay(ReservationStatus::CheckedIn, '2026-06-09', '2026-06-12');
    $leavingToday = dailyStay(ReservationStatus::CheckedIn, '2026-06-08', '2026-06-10');
    $overdue = dailyStay(ReservationStatus::CheckedIn, '2026-06-01', '2026-06-05');
    $early = dailyStay(ReservationStatus::CheckedIn, '2026-06-12', '2026-06-14');
    $confirmed = dailyStay(ReservationStatus::Confirmed, '2026-06-10', '2026-06-12');
    $checkedOut = dailyStay(ReservationStatus::CheckedOut, '2026-06-08', '2026-06-10');

    dailyView(DailyOperationsView::InHouse)
        ->assertCanSeeTableRecords([$current, $leavingToday, $overdue, $early])
        ->assertCanNotSeeTableRecords([$confirmed, $checkedOut]);
});

// Departures

it('lists checked-in reservations departing today or earlier in Departures', function () {
    $today = dailyStay(ReservationStatus::CheckedIn, '2026-06-08', '2026-06-10');
    $overdue = dailyStay(ReservationStatus::CheckedIn, '2026-06-05', '2026-06-09');
    $tomorrow = dailyStay(ReservationStatus::CheckedIn, '2026-06-08', '2026-06-11');
    $checkedOut = dailyStay(ReservationStatus::CheckedOut, '2026-06-05', '2026-06-09');
    $confirmed = dailyStay(ReservationStatus::Confirmed, '2026-06-08', '2026-06-10');

    dailyView(DailyOperationsView::Departures)
        ->assertCanSeeTableRecords([$today, $overdue])
        ->assertCanNotSeeTableRecords([$tomorrow, $checkedOut, $confirmed]);
});

it('marks departures with an earlier departure date as overdue', function () {
    $today = dailyStay(ReservationStatus::CheckedIn, '2026-06-08', '2026-06-10');
    $overdue = dailyStay(ReservationStatus::CheckedIn, '2026-06-05', '2026-06-09');

    dailyView(DailyOperationsView::Departures)
        ->assertTableColumnStateSet('overdue', true, $overdue)
        ->assertTableColumnStateSet('overdue', null, $today);
});

it('does not track overdue in In-house', function () {
    dailyView(DailyOperationsView::InHouse)
        ->assertTableColumnDoesNotExist('overdue');
});

// Today in the property's time zone

it('computes today in the property time zone', function () {
    // 23:30 UTC on 10 June is already 11 June in Kyiv
    $this->travelTo(CarbonImmutable::parse('2026-06-10 23:30:00', 'UTC'));

    $arrivingTodayInKyiv = dailyStay(ReservationStatus::Confirmed, '2026-06-11', '2026-06-12');
    $arrivingTomorrowInKyiv = dailyStay(ReservationStatus::Confirmed, '2026-06-12', '2026-06-13');

    dailyView(DailyOperationsView::Arrivals)
        ->assertCanSeeTableRecords([$arrivingTodayInKyiv])
        ->assertCanNotSeeTableRecords([$arrivingTomorrowInKyiv])
        ->assertTableColumnStateSet('overdue', null, $arrivingTodayInKyiv);
});

// Withdrawn units

it('flags reservations on a withdrawn unit in every view', function (DailyOperationsView $view, ReservationStatus $status) {
    $withdrawn = Reservation::factory()->status($status)->create([
        'arrival_date' => '2026-06-09',
        'departure_date' => '2026-06-10',
    ]);
    $withdrawn->unit->withdraw();
    $onSale = Reservation::factory()->status($status)->create([
        'arrival_date' => '2026-06-09',
        'departure_date' => '2026-06-10',
    ]);

    dailyView($view)
        ->assertCanSeeTableRecords([$withdrawn, $onSale])
        ->assertTableColumnStateSet('unit_withdrawn', true, $withdrawn)
        ->assertTableColumnStateSet('unit_withdrawn', null, $onSale)
        ->assertSee(__('lodgekit::unit.status.withdrawn'));
})->with([
    'arrivals' => [DailyOperationsView::Arrivals, ReservationStatus::Confirmed],
    'in-house' => [DailyOperationsView::InHouse, ReservationStatus::CheckedIn],
    'departures' => [DailyOperationsView::Departures, ReservationStatus::CheckedIn],
]);

// Staff actions

it('lets staff act on a reservation from the view', function () {
    $reservation = dailyStay(ReservationStatus::Confirmed, '2026-06-10', '2026-06-12');

    dailyView(DailyOperationsView::Arrivals)
        ->assertTableActionVisible('reservation_check_in', $reservation)
        ->callTableAction('reservation_check_in', $reservation);

    expect($reservation->fresh()->status)->toBe(ReservationStatus::CheckedIn);
});

it('links a row to the reservation page', function () {
    $reservation = dailyStay(ReservationStatus::Confirmed, '2026-06-10', '2026-06-12');

    $this->get(DailyOperationsResource::getUrl('index', configuration: 'arrivals'))
        ->assertSee(ReservationResource::getUrl('view', ['record' => $reservation]), false);
});

// Configuration by the plugin

function dailyPanelWith(LodgekitPlugin $plugin): Panel
{
    return Panel::make()->id('configured')->path('configured')->plugin($plugin);
}

function dailyRegisteredViews(Panel $panel): array
{
    return collect($panel->getResourceConfigurations())
        ->filter(fn ($configuration): bool => $configuration->getResource() === DailyOperationsResource::class)
        ->map(fn ($configuration): string => $configuration->getKey())
        ->values()
        ->all();
}

it('registers every view by default', function () {
    expect(dailyRegisteredViews(dailyPanelWith(LodgekitPlugin::make())))->toBe(['arrivals', 'in-house', 'departures']);
});

it('lets each view be disabled fluently', function () {
    $plugin = LodgekitPlugin::make()->arrivals(false)->departures(false);

    expect($plugin->arrivals(false))->toBe($plugin)
        ->and(dailyRegisteredViews(dailyPanelWith($plugin)))->toBe(['in-house'])
        ->and(dailyRegisteredViews(dailyPanelWith(LodgekitPlugin::make()->inHouse(false))))->toBe(['arrivals', 'departures']);
});

it('lets a disabled view be enabled again', function () {
    $plugin = LodgekitPlugin::make()->arrivals(false)->arrivals();

    expect(dailyRegisteredViews(dailyPanelWith($plugin)))->toBe(['arrivals', 'in-house', 'departures']);
});

it('lets each view be relabelled fluently, with a string or a closure', function () {
    $plugin = LodgekitPlugin::make()
        ->arrivalsLabel('Check-ins')
        ->inHouseLabel(fn (): string => 'Now staying')
        ->departuresLabel('Check-outs');

    expect($plugin->arrivalsLabel('Check-ins'))->toBe($plugin)
        ->and($plugin->getDailyOperationsLabel(DailyOperationsView::Arrivals))->toBe('Check-ins')
        ->and($plugin->getDailyOperationsLabel(DailyOperationsView::InHouse))->toBe('Now staying')
        ->and($plugin->getDailyOperationsLabel(DailyOperationsView::Departures))->toBe('Check-outs');
});

it('shows the label in the navigation and the page title', function () {
    Filament::getCurrentPanel()->getPlugin('lodgekit')->arrivalsLabel('Check-ins');

    Filament::setCurrentResourceConfigurationKey('arrivals');

    expect(DailyOperationsResource::getNavigationLabel())->toBe('Check-ins')
        ->and(DailyOperationsResource::getTitleCasePluralModelLabel())->toBe('Check-ins');

    dailyView(DailyOperationsView::Arrivals)->assertSee('Check-ins');
});

it('falls back to the translated label when none is set', function () {
    Filament::setCurrentResourceConfigurationKey('in-house');

    expect(DailyOperationsResource::getNavigationLabel())->toBe(__('lodgekit::daily_operations.views.in_house'));

    app()->setLocale('uk');

    expect(DailyOperationsResource::getNavigationLabel())->toBe(__('lodgekit::daily_operations.views.in_house', locale: 'uk'))
        ->and(DailyOperationsResource::getNavigationLabel())->not->toBe(__('lodgekit::daily_operations.views.in_house', locale: 'en'));
});

it('puts the views in the navigation group of the plugin', function () {
    Filament::setCurrentResourceConfigurationKey('departures');

    expect(DailyOperationsResource::getNavigationGroup())->toBe('Stays');
});

it('gives each view its own navigation item', function () {
    $items = collect(Filament::getNavigation())
        ->flatMap(fn ($group) => $group->getItems())
        ->filter(fn ($item): bool => str_contains((string) $item->getUrl(), 'daily-operations'))
        ->values();

    expect($items->map(fn ($item): string => $item->getLabel())->all())->toBe([
        __('lodgekit::daily_operations.views.arrivals'),
        __('lodgekit::daily_operations.views.in_house'),
        __('lodgekit::daily_operations.views.departures'),
    ])
        ->and($items->map(fn ($item): string => $item->getUrl())->unique())->toHaveCount(3)
        ->and($items->map(fn ($item): string => $item->getKey())->unique())->toHaveCount(3);
});

it('relies on the host policy', function () {
    Gate::policy(Reservation::class, ReadOnlyReservationPolicy::class);
    $reservation = dailyStay(ReservationStatus::Confirmed, '2026-06-10', '2026-06-12');

    dailyView(DailyOperationsView::Arrivals)
        ->assertTableActionHidden('reservation_check_in', $reservation);
});

it('explains in the daily views that the reservation changed when a stale action is clicked', function (DailyOperationsView $view) {
    $reservation = Reservation::factory()->status(ReservationStatus::Confirmed)->create([
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-12',
    ]);
    $page = dailyView($view);

    $reservation->forceFill(['status' => ReservationStatus::Cancelled])->save();

    $page->call('mountAction', 'reservation_check_in', [], ['table' => true, 'recordKey' => (string) $reservation->getKey()])
        ->assertNotified(__('lodgekit::reservation.action_stale'));
})->with([
    'arrivals' => DailyOperationsView::Arrivals,
    'in-house' => DailyOperationsView::InHouse,
    'departures' => DailyOperationsView::Departures,
]);
