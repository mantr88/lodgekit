<?php

use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Lodgekit\Contracts\ReservationPricing;
use Lodgekit\Enums\DailyOperationsView;
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Filament\Resources\DailyOperationsResource\Pages\ListDailyOperations;
use Lodgekit\Filament\Resources\GuestResource\Pages\EditGuest;
use Lodgekit\Filament\Resources\GuestResource\RelationManagers\ReservationsRelationManager;
use Lodgekit\Filament\Resources\ReservationResource\Pages\CreateReservation;
use Lodgekit\Filament\Resources\ReservationResource\Pages\ListReservations;
use Lodgekit\Filament\Resources\ReservationResource\Pages\ViewReservation;
use Lodgekit\Lodgekit;
use Lodgekit\LodgekitServiceProvider;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationAction;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;
use Lodgekit\NightlyRatePricing;
use Lodgekit\ReservationChange;
use Lodgekit\Support\CurrentProperty;
use Lodgekit\Support\Money;
use Lodgekit\Tests\Support\FakeExtensionPricing;
use Lodgekit\Tests\Support\TestUser;

use function Pest\Livewire\livewire;

// DB-sensitive: an extension writes inside the reservation's transaction, and a failure rolls all of it back.
pest()->group('db-sensitive');

beforeEach(function () {
    createTestProperty();
});

function threeNightStay(): Reservation
{
    return Reservation::factory()->create([
        'arrival_date' => '2026-06-01',
        'departure_date' => '2026-06-04',
        'nightly_rate' => 100000,
    ]);
}

it('prices a reservation at its nightly rate times its nights without an extension', function () {
    expect(Lodgekit::pricing())->toBeInstanceOf(NightlyRatePricing::class)
        ->and(app(ReservationPricing::class))->toBe(Lodgekit::pricing())
        ->and(threeNightStay()->total)->toBe(300000);
});

it('takes every total from the pricing an extension binds', function () {
    FakeExtensionPricing::install();

    expect(threeNightStay()->total)->toBe(400000);
});

it('keeps the pricing of an extension that registered before Lodgekit', function () {
    $pricing = FakeExtensionPricing::install();

    app()->getProvider(LodgekitServiceProvider::class)->packageRegistered();

    expect(Lodgekit::pricing())->toBe($pricing);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function book(array $attributes = []): Reservation
{
    return Lodgekit::createReservation([
        'unit_id' => Unit::factory()->create()->id,
        'guest_id' => Guest::factory()->create()->id,
        'arrival_date' => '2026-06-01',
        'departure_date' => '2026-06-04',
        'nightly_rate' => 100000,
        ...$attributes,
    ]);
}

it('tells the extension about a creation, with everything the caller passed', function () {
    $pricing = FakeExtensionPricing::install();
    $unit = Unit::factory()->create();

    $reservation = book(['unit_id' => null, 'unit' => $unit, 'promo_code' => 'SPRING']);

    expect($pricing->changes)->toHaveCount(1);
    $change = $pricing->changes[0];

    expect($change->isCreation())->toBeTrue()
        ->and($change->isEdit())->toBeFalse()
        ->and($change->before)->toBeNull()
        ->and($change->action)->toBeNull()
        ->and($change->after->id)->toBe($reservation->id)
        ->and($change->after->unit_id)->toBe($unit->id)
        ->and($change->attributes['promo_code'])->toBe('SPRING')
        ->and($change->attributes['unit'])->toBe($unit)
        ->and($reservation->total)->toBe(400000);
});

it('gives the extension the stored state of a creation, on a model of its own', function () {
    $pricing = FakeExtensionPricing::install();
    $pricing->afterSaving = function (ReservationChange $change): void {
        $change->after->nightly_rate = 1;
    };

    $reservation = book();

    // No creator was named, so these hold what the database filled in
    expect($pricing->changes[0]->after->getAttributes())->toHaveKeys(['created_by_type', 'created_by_id'])
        ->and($reservation->nightly_rate)->toBe(100000);
});

it('tells the extension about an edit, with the state before and after', function () {
    $pricing = FakeExtensionPricing::install();
    $reservation = book();

    Lodgekit::updateReservation($reservation, ['departure_date' => '2026-06-03', 'promo_code' => 'SPRING']);

    $change = $pricing->changes[1];

    expect($change->isEdit())->toBeTrue()
        ->and($change->isCreation())->toBeFalse()
        ->and($change->action)->toBeNull()
        ->and($change->before?->departure_date->toDateString())->toBe('2026-06-04')
        ->and($change->after->departure_date->toDateString())->toBe('2026-06-03')
        ->and($change->attributes)->toBe(['departure_date' => '2026-06-03', 'promo_code' => 'SPRING'])
        ->and($reservation->total)->toBe(300000);
});

it('gives the extension the stored state before an edit, not what the caller model holds', function () {
    $pricing = FakeExtensionPricing::install();
    $reservation = book();
    $reservation->nightly_rate = 1;

    Lodgekit::updateReservation($reservation, ['departure_date' => '2026-06-03']);

    expect($pricing->changes[1]->before?->nightly_rate)->toBe(100000)
        ->and($pricing->changes[1]->after->nightly_rate)->toBe(1);
});

it('tells the extension about every reservation action', function (ReservationStatus $from, ReservationActionType $action) {
    $pricing = FakeExtensionPricing::install();
    $reservation = Reservation::factory()->status($from)->create();
    if ($action === ReservationActionType::UndoCheckOut) {
        ReservationAction::factory()->create(['reservation_id' => $reservation->id, 'action' => ReservationActionType::CheckOut, 'performed_at' => now('UTC')]);
    }
    if ($action === ReservationActionType::MarkNoShow) {
        $this->travelTo($reservation->arrival_date->addDay());
    }

    Lodgekit::performReservationAction($reservation, $action);

    $change = $pricing->changes[0];

    expect($pricing->changes)->toHaveCount(1)
        ->and($change->action)->toBe($action)
        ->and($change->isCreation())->toBeFalse()
        ->and($change->isEdit())->toBeFalse()
        ->and($change->attributes)->toBe([])
        ->and($change->before?->status)->toBe($from)
        ->and($change->after->status)->toBe($action->toStatus());
})->with([
    [ReservationStatus::Pending, ReservationActionType::Confirm],
    [ReservationStatus::Confirmed, ReservationActionType::CheckIn],
    [ReservationStatus::CheckedIn, ReservationActionType::CheckOut],
    [ReservationStatus::Confirmed, ReservationActionType::Cancel],
    [ReservationStatus::Confirmed, ReservationActionType::MarkNoShow],
    [ReservationStatus::Cancelled, ReservationActionType::Reopen],
    [ReservationStatus::CheckedOut, ReservationActionType::UndoCheckOut],
]);

it('shows an early check-out as the check-out action with an earlier departure date, and its undo as its own action', function () {
    $pricing = FakeExtensionPricing::install();
    $this->travelTo(CarbonImmutable::parse('2026-06-02 10:00:00', 'Europe/Kyiv'));
    $reservation = book();
    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckIn);

    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut);
    $checkOut = $pricing->changes[2];

    Lodgekit::performReservationAction($reservation, ReservationActionType::UndoCheckOut);
    $undo = $pricing->changes[3];

    expect($checkOut->action)->toBe(ReservationActionType::CheckOut)
        ->and($checkOut->before?->departure_date->toDateString())->toBe('2026-06-04')
        ->and($checkOut->after->departure_date->toDateString())->toBe('2026-06-02')
        ->and($undo->action)->toBe(ReservationActionType::UndoCheckOut)
        ->and($undo->before?->departure_date->toDateString())->toBe('2026-06-02')
        ->and($undo->after->departure_date->toDateString())->toBe('2026-06-04');
});

it('saves nothing of a creation when the extension throws', function (Throwable $failure) {
    $pricing = FakeExtensionPricing::install();
    $pricing->afterSaving = fn () => throw $failure;

    expect(fn () => book())->toThrow($failure::class)
        ->and(Reservation::query()->count())->toBe(0)
        ->and(ReservationNight::query()->count())->toBe(0)
        ->and($pricing->storedCount())->toBe(0);
})->with('extension failures');

it('saves nothing of an edit when the extension throws, and leaves the caller model as it was', function (Throwable $failure) {
    $pricing = FakeExtensionPricing::install();
    $reservation = book();
    $pricing->afterSaving = fn () => throw $failure;

    expect(fn () => Lodgekit::updateReservation($reservation, ['departure_date' => '2026-06-06', 'nightly_rate' => 1]))
        ->toThrow($failure::class);

    expect($reservation->departure_date->toDateString())->toBe('2026-06-04')
        ->and($reservation->nightly_rate)->toBe(100000)
        ->and($reservation->isDirty())->toBeFalse()
        ->and($reservation->fresh()?->departure_date->toDateString())->toBe('2026-06-04')
        ->and($reservation->fresh()?->total)->toBe(400000)
        ->and(ReservationNight::query()->count())->toBe(3);
})->with('extension failures');

it('saves an edit that is retried after a deadlock', function () {
    // A nested transaction is never retried, so leave the one that wraps each test
    DB::rollBack();
    // What this test writes is committed, so the next test must start from a fresh database
    RefreshDatabaseState::$migrated = false;
    app(CurrentProperty::class)->forget();
    createTestProperty();
    $reservation = book();

    $pricing = new class extends NightlyRatePricing
    {
        public int $attempts = 0;

        public function reservationSaved(ReservationChange $change): void
        {
            if (++$this->attempts === 1) {
                throw new PDOException('Deadlock found when trying to get lock');
            }
        }
    };
    app()->instance(ReservationPricing::class, $pricing);

    Lodgekit::updateReservation($reservation, ['departure_date' => '2026-06-03']);

    expect($pricing->attempts)->toBe(2)
        ->and($reservation->fresh()?->departure_date->toDateString())->toBe('2026-06-03')
        ->and(ReservationNight::query()->count())->toBe(2);
});

it('saves nothing of an action when the extension throws', function (Throwable $failure) {
    $pricing = FakeExtensionPricing::install();
    $reservation = book();
    $pricing->afterSaving = fn () => throw $failure;

    expect(fn () => Lodgekit::performReservationAction($reservation, ReservationActionType::Cancel))
        ->toThrow($failure::class);

    expect($reservation->fresh()?->status)->toBe(ReservationStatus::Confirmed)
        ->and(ReservationNight::query()->count())->toBe(3)
        ->and(ReservationAction::query()->count())->toBe(0);
})->with('extension failures');

it('saves nothing of an action that claims nights again when the extension throws', function () {
    $pricing = FakeExtensionPricing::install();
    $reservation = Reservation::factory()->status(ReservationStatus::Cancelled)->create();
    $pricing->afterSaving = fn () => throw uniqueViolation();

    // The extension's own unique index is not a lost race for the unit
    expect(fn () => Lodgekit::performReservationAction($reservation, ReservationActionType::Reopen))
        ->toThrow(UniqueConstraintViolationException::class);

    expect($reservation->fresh()?->status)->toBe(ReservationStatus::Cancelled)
        ->and(ReservationNight::query()->count())->toBe(0);
});

it('asks the extension for a quote, with the party size when one is given', function () {
    $roomType = RoomType::factory()->create(['base_price' => 100000]);

    FakeExtensionPricing::install();

    expect(Lodgekit::quote()->quote($roomType, '2026-06-01', '2026-06-04')->minorUnits)->toBe(400000)
        ->and(Lodgekit::quote()->quote($roomType->id, '2026-06-01', '2026-06-04', 2, 1)->minorUnits)->toBe(400003);
});

it('quotes the base price times the nights without an extension, whatever the party size', function () {
    $roomType = RoomType::factory()->create(['base_price' => 100000]);

    expect(Lodgekit::quote()->quote($roomType, '2026-06-01', '2026-06-04', adults: 2, children: 1)->minorUnits)->toBe(300000);
});

it('prefills the form with the base price, not a quote divided by its nights', function () {
    actingAsPanelUser();
    $roomType = RoomType::factory()->create(['base_price' => 100000]);
    FakeExtensionPricing::install();

    livewire(CreateReservation::class)
        ->set('data.arrival_date', '2026-06-01')
        ->set('data.departure_date', '2026-06-04')
        ->set('data.room_type_id', $roomType->id)
        ->assertSet('data.nightly_rate', '1000.00');
});

it('shows the totals of the extension in the list, on the view page and in the guest history', function () {
    actingAsPanelUser();
    FakeExtensionPricing::install();
    $reservation = book();

    livewire(ListReservations::class)->assertTableColumnFormattedStateSet('total', Money::format(400000), $reservation);
    livewire(ViewReservation::class, ['record' => $reservation->id])->assertSee(Money::format(400000));
    livewire(ReservationsRelationManager::class, ['ownerRecord' => $reservation->guest, 'pageClass' => EditGuest::class])
        ->assertTableColumnFormattedStateSet('total', Money::format(400000), $reservation);
});

/**
 * Stays of one guest in every status, so that each kind of row is on the list.
 */
function staysInEveryStatus(Guest $guest, int $count): void
{
    $statuses = ReservationStatus::cases();

    for ($i = 0; $i < $count; $i++) {
        // CheckedOut first: its row asks the action history whether the check-out can be undone
        $status = $statuses[($i + 3) % count($statuses)];
        $reservation = Reservation::factory()->status($status)->create(['guest_id' => $guest->id]);

        if ($status === ReservationStatus::CheckedOut) {
            ReservationAction::factory()->create(['reservation_id' => $reservation->id, 'action' => ReservationActionType::CheckOut, 'performed_at' => now('UTC')]);
        }
    }
}

it('runs as many queries for the reservation list with 50 rows as with 1', function (bool $extension) {
    actingAsPanelUser();
    if ($extension) {
        FakeExtensionPricing::install();
    }
    $guest = Guest::factory()->create();
    $list = fn () => livewire(ListReservations::class)->set('tableRecordsPerPage', 50);

    staysInEveryStatus($guest, 1);
    $list(); // Warms up what is loaded only once, such as the property
    $forOne = countQueries($list);

    staysInEveryStatus($guest, 49);

    expect(countQueries($list))->toBe($forOne);
})->with(['without an extension' => false, 'with an extension that loads its own data' => true]);

it('runs as many queries for the guest history with 50 rows as with 1', function (bool $extension) {
    actingAsPanelUser();
    if ($extension) {
        FakeExtensionPricing::install();
    }
    $guest = Guest::factory()->create();
    $history = fn () => livewire(ReservationsRelationManager::class, ['ownerRecord' => $guest, 'pageClass' => EditGuest::class])
        ->set('tableRecordsPerPage', 50);

    staysInEveryStatus($guest, 1);
    $history();
    $forOne = countQueries($history);

    staysInEveryStatus($guest, 49);

    expect(countQueries($history))->toBe($forOne);
})->with(['without an extension' => false, 'with an extension that loads its own data' => true]);

it('runs as many queries for a daily view with 50 rows as with 1', function (DailyOperationsView $view) {
    actingAsPanelUser();
    FakeExtensionPricing::install();
    $today = Lodgekit::property()->today();
    [$status, $arrival, $departure] = match ($view) {
        DailyOperationsView::Arrivals => [ReservationStatus::Confirmed, $today, $today->addDays(2)],
        DailyOperationsView::InHouse => [ReservationStatus::CheckedIn, $today->subDay(), $today->addDay()],
        DailyOperationsView::Departures => [ReservationStatus::CheckedIn, $today->subDays(2), $today],
    };
    $stays = fn (int $count) => Reservation::factory()->status($status)->count($count)
        ->create(['arrival_date' => $arrival, 'departure_date' => $departure]);
    Filament::setCurrentResourceConfigurationKey($view->value);
    $list = fn () => livewire(ListDailyOperations::class)->set('tableRecordsPerPage', 50);

    $stays(1);
    $list(); // Warms up what is loaded only once, such as the property
    $forOne = countQueries($list);

    $stays(49);

    expect(countQueries($list))->toBe($forOne);
})->with(DailyOperationsView::cases());

function actingAsPanelUser(): void
{
    Filament::setCurrentPanel('admin');
    test()->actingAs(TestUser::make());
}

function uniqueViolation(): UniqueConstraintViolationException
{
    return new UniqueConstraintViolationException('testing', 'insert into extension_totals', [], new PDOException('UNIQUE constraint failed'));
}

dataset('extension failures', [
    'its own exception' => [new RuntimeException('The extension refused.')],
    'its own unique index' => fn () => uniqueViolation(),
]);
