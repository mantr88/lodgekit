<?php

use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Panel;
use Illuminate\Support\Facades\Gate;
use Livewire\Features\SupportTesting\Testable;
use Lodgekit\Enums\DailyOperationsView;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Filament\Resources\DailyOperationsResource\Pages\ListDailyOperations;
use Lodgekit\Filament\Widgets\TodayStatsWidget;
use Lodgekit\Lodgekit;
use Lodgekit\LodgekitPlugin;
use Lodgekit\Models\Property;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\Unit;
use Lodgekit\Support\Occupancy;
use Lodgekit\Tests\Support\DenyViewAnyReservationPolicy;
use Lodgekit\Tests\Support\TestUser;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');

    $this->actingAs(TestUser::create(['name' => 'John Staff', 'email' => 'john@example.test', 'password' => 'secret']));

    createTestProperty();
    $this->travelTo(CarbonImmutable::parse('2026-06-10 09:00:00', 'Europe/Kyiv'));
});

function widgetStay(ReservationStatus $status, string $arrival, string $departure, ?Unit $unit = null): Reservation
{
    return Reservation::factory()->status($status)->create([
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        ...($unit instanceof Unit ? ['unit_id' => $unit->id] : []),
    ]);
}

/**
 * The stats the widget shows, as label => value.
 *
 * @return array<string, mixed>
 */
function todayStats(): array
{
    $widget = livewire(TodayStatsWidget::class)->instance();
    $method = new ReflectionMethod($widget, 'getStats');

    return collect($method->invoke($widget))
        ->mapWithKeys(fn ($stat): array => [(string) $stat->getLabel() => $stat->getValue()])
        ->all();
}

function widgetView(DailyOperationsView $view): Testable
{
    Filament::setCurrentResourceConfigurationKey($view->value);

    return livewire(ListDailyOperations::class);
}

// Figures

it('shows arrivals, departures, in-house and occupancy for today', function () {
    widgetStay(ReservationStatus::Confirmed, '2026-06-10', '2026-06-12');
    widgetStay(ReservationStatus::CheckedIn, '2026-06-08', '2026-06-10');

    expect(todayStats())->toHaveKeys([
        __('lodgekit::dashboard.stats.arrivals'),
        __('lodgekit::dashboard.stats.departures'),
        __('lodgekit::dashboard.stats.in_house'),
        __('lodgekit::dashboard.stats.occupancy'),
    ]);
});

it('counts the same reservations as the Arrivals, In-house and Departures views', function () {
    // Arrivals: due today (2), overdue (1)
    widgetStay(ReservationStatus::Confirmed, '2026-06-10', '2026-06-12');
    widgetStay(ReservationStatus::Pending, '2026-06-10', '2026-06-11');
    widgetStay(ReservationStatus::Confirmed, '2026-06-08', '2026-06-12');
    // Not arrivals: tomorrow, cancelled, no-show
    widgetStay(ReservationStatus::Confirmed, '2026-06-11', '2026-06-12');
    widgetStay(ReservationStatus::Cancelled, '2026-06-10', '2026-06-12');
    widgetStay(ReservationStatus::NoShow, '2026-06-09', '2026-06-12');
    // In-house: leaving today, overdue, staying on
    widgetStay(ReservationStatus::CheckedIn, '2026-06-08', '2026-06-10');
    widgetStay(ReservationStatus::CheckedIn, '2026-06-01', '2026-06-05');
    widgetStay(ReservationStatus::CheckedIn, '2026-06-09', '2026-06-14');
    // Checked out is neither
    widgetStay(ReservationStatus::CheckedOut, '2026-06-08', '2026-06-10');

    $stats = todayStats();

    expect($stats[__('lodgekit::dashboard.stats.arrivals')])->toBe(3)
        ->and($stats[__('lodgekit::dashboard.stats.in_house')])->toBe(3)
        ->and($stats[__('lodgekit::dashboard.stats.departures')])->toBe(2);

    widgetView(DailyOperationsView::Arrivals)->assertCountTableRecords($stats[__('lodgekit::dashboard.stats.arrivals')]);
    widgetView(DailyOperationsView::InHouse)->assertCountTableRecords($stats[__('lodgekit::dashboard.stats.in_house')]);
    widgetView(DailyOperationsView::Departures)->assertCountTableRecords($stats[__('lodgekit::dashboard.stats.departures')]);
});

it('shows zeros when nothing is due', function () {
    $stats = todayStats();

    expect($stats[__('lodgekit::dashboard.stats.arrivals')])->toBe(0)
        ->and($stats[__('lodgekit::dashboard.stats.in_house')])->toBe(0)
        ->and($stats[__('lodgekit::dashboard.stats.departures')])->toBe(0);
});

it('counts today in the property time zone', function () {
    // 23:30 UTC on 10 June is already 11 June in Kyiv
    $this->travelTo(CarbonImmutable::parse('2026-06-10 23:30:00', 'UTC'));

    widgetStay(ReservationStatus::Confirmed, '2026-06-11', '2026-06-12');
    widgetStay(ReservationStatus::Confirmed, '2026-06-12', '2026-06-13');

    expect(todayStats()[__('lodgekit::dashboard.stats.arrivals')])->toBe(1);
});

// Occupancy

it('shows occupancy tonight as the share of units not withdrawn that are occupied', function () {
    $units = Unit::factory()->count(4)->create();

    widgetStay(ReservationStatus::Confirmed, '2026-06-10', '2026-06-12', $units[0]);
    widgetStay(ReservationStatus::CheckedIn, '2026-06-09', '2026-06-11', $units[1]);
    // Leaves this morning: the unit is free tonight
    widgetStay(ReservationStatus::CheckedOut, '2026-06-08', '2026-06-10', $units[2]);
    // A withdrawn unit counts neither as occupied nor as a unit that could be
    widgetStay(ReservationStatus::CheckedIn, '2026-06-10', '2026-06-12', $units[3]);
    $units[3]->withdraw();

    // 2 of the 3 units on sale
    expect(todayStats()[__('lodgekit::dashboard.stats.occupancy')])->toBe('67%');
});

it('does not count a reservation that does not occupy nights as occupancy', function () {
    $units = Unit::factory()->count(2)->create();

    widgetStay(ReservationStatus::Cancelled, '2026-06-10', '2026-06-12', $units[0]);
    widgetStay(ReservationStatus::NoShow, '2026-06-08', '2026-06-12', $units[1]);

    expect(todayStats()[__('lodgekit::dashboard.stats.occupancy')])->toBe('0%');
});

it('shows a dash for occupancy when no unit is on sale', function () {
    $unit = Unit::factory()->create();
    $unit->withdraw();

    expect(todayStats()[__('lodgekit::dashboard.stats.occupancy')])->toBe(__('lodgekit::dashboard.occupancy_none'));
});

it('answers occupancy for any night through the availability service', function () {
    $units = Unit::factory()->count(4)->create();
    widgetStay(ReservationStatus::Confirmed, '2026-06-20', '2026-06-22', $units[0]);
    widgetStay(ReservationStatus::Confirmed, '2026-06-21', '2026-06-23', $units[1]);

    $occupancy = Lodgekit::availability()->occupancy('2026-06-21');

    expect($occupancy)->toBeInstanceOf(Occupancy::class)
        ->and($occupancy->occupied)->toBe(2)
        ->and($occupancy->sellable)->toBe(4)
        ->and($occupancy->percentage())->toBe(50)
        ->and(Lodgekit::availability()->occupancy('2026-06-22')->occupied)->toBe(1)
        ->and(Lodgekit::availability()->occupancy('2026-06-23')->occupied)->toBe(0);
});

it('has no percentage for no units on sale', function () {
    expect((new Occupancy(occupied: 0, sellable: 0))->percentage())->toBeNull()
        ->and((new Occupancy(occupied: 1, sellable: 3))->percentage())->toBe(33)
        ->and((new Occupancy(occupied: 2, sellable: 3))->percentage())->toBe(67);
});

it('renders the widget', function () {
    widgetStay(ReservationStatus::Confirmed, '2026-06-10', '2026-06-12');

    livewire(TodayStatsWidget::class)
        ->assertSee(__('lodgekit::dashboard.stats.arrivals'))
        ->assertSee(__('lodgekit::dashboard.stats.occupancy'));
});

// Visibility

it('is hidden until the property is configured', function () {
    Property::query()->delete();

    expect(TodayStatsWidget::canView())->toBeFalse();
});

it('is shown to staff who may view reservations', function () {
    expect(TodayStatsWidget::canView())->toBeTrue();
});

it('is hidden from staff who may not view reservations', function () {
    Gate::policy(Reservation::class, DenyViewAnyReservationPolicy::class);

    expect(TodayStatsWidget::canView())->toBeFalse();
});

// Registration by the plugin

function widgetPanelWith(LodgekitPlugin $plugin): Panel
{
    return Panel::make()->id('configured')->path('configured')->plugin($plugin);
}

it('registers the widget in the panel by default', function () {
    expect(Filament::getCurrentPanel()->getWidgets())->toContain(TodayStatsWidget::class)
        ->and(widgetPanelWith(LodgekitPlugin::make())->getWidgets())->toContain(TodayStatsWidget::class);
});

it('lets the widget be disabled fluently', function () {
    $plugin = LodgekitPlugin::make()->dashboardWidgets(false);

    expect($plugin->dashboardWidgets(false))->toBe($plugin)
        ->and($plugin->isDashboardWidgetsEnabled())->toBeFalse()
        ->and(widgetPanelWith($plugin)->getWidgets())->not->toContain(TodayStatsWidget::class);
});

it('lets a disabled widget be enabled again', function () {
    $plugin = LodgekitPlugin::make()->dashboardWidgets(false)->dashboardWidgets();

    expect(widgetPanelWith($plugin)->getWidgets())->toContain(TodayStatsWidget::class);
});
