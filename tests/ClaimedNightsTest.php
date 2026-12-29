<?php

use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Exceptions\UnitNotAvailable;
use Lodgekit\Filament\Resources\ReservationResource\Pages\EditReservation;
use Lodgekit\Filament\Resources\UnitResource;
use Lodgekit\Filament\Resources\UnitResource\Pages\EditUnit;
use Lodgekit\Filament\Resources\UnitResource\Pages\ListUnits;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\Unit;
use Lodgekit\Tests\Support\TestUser;

use function Pest\Livewire\livewire;

// Nights claimed by something other than a reservation (ADR-0003), proven on SQLite, MySQL and Postgres in CI.
pest()->group('db-sensitive');

beforeEach(function () {
    letNightsStandWithoutReservation();
    createTestProperty();
});

/**
 * Alters the night rows table the way an extension would.
 *
 * MySQL commits implicitly on ALTER TABLE, so the change is made between two test transactions, and the next
 * test migrates afresh.
 */
function letNightsStandWithoutReservation(): void
{
    DB::select('select 1');
    DB::connection()->rollBack(0);

    Schema::table('reservation_nights', function (Blueprint $table): void {
        $table->unsignedBigInteger('reservation_id')->nullable()->change();
    });

    RefreshDatabaseState::$migrated = false;
    DB::connection()->beginTransaction();
}

function claimNights(Unit $unit, string ...$nights): void
{
    ReservationNight::query()->insert(array_map(
        fn (string $night): array => ['reservation_id' => null, 'unit_id' => $unit->id, 'night' => $night],
        $nights,
    ));
}

/**
 * The message a refusal shows on the unit field.
 */
function refusalOf(Closure $attempt): ?string
{
    try {
        $attempt();
    } catch (UnitNotAvailable $exception) {
        return $exception->errors()['unit_id'][0];
    }

    return null;
}

function takenOn(Unit $unit, string $nights): string
{
    return (string) __('lodgekit::reservation.unit_not_available_on_nights', [
        'the_unit' => "Unit {$unit->name} ({$unit->roomType->name})",
        'nights' => $nights,
    ]);
}

function bookUnit(Unit $unit, string $arrival, string $departure): Reservation
{
    return Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => Guest::factory()->create()->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
    ]);
}

it('refuses a new reservation on claimed nights, naming them', function () {
    $unit = Unit::factory()->create();
    claimNights($unit, '2026-06-03', '2026-06-02', '2026-06-09');

    expect(refusalOf(fn () => bookUnit($unit, '2026-06-01', '2026-06-05')))->toBe(takenOn($unit, '2 Jun 2026 – 3 Jun 2026'))
        ->and(Reservation::query()->count())->toBe(0);
});

it('refuses moving a reservation onto claimed nights, naming them', function () {
    $unit = Unit::factory()->create();
    $reservation = bookUnit($unit, '2026-06-01', '2026-06-03');
    claimNights($unit, '2026-06-04');

    expect(refusalOf(fn () => Lodgekit::updateReservation($reservation, ['departure_date' => '2026-06-06'])))->toBe(takenOn($unit, '4 Jun 2026'))
        ->and($reservation->fresh()->departure_date->toDateString())->toBe('2026-06-03');
});

it('still names a conflicting reservation when claimed nights come before it', function () {
    $unit = Unit::factory()->create();
    claimNights($unit, '2026-06-01');
    $other = bookUnit($unit, '2026-06-02', '2026-06-04');

    expect(refusalOf(fn () => bookUnit($unit, '2026-06-01', '2026-06-04')))->toContain($other->reference);
});

/**
 * Today is 2026-06-10 in the property's time zone. Frozen as a UTC instant: older Carbon gives the models' dates
 * the time zone of the frozen time instead of the application's.
 */
function todayIsJuneTenth(): void
{
    test()->travelTo(CarbonImmutable::parse('2026-06-10 09:00:00', 'Europe/Kyiv')->utc());
}

it('refuses to reopen a reservation whose nights were claimed', function () {
    todayIsJuneTenth();
    $unit = Unit::factory()->create();
    $reservation = bookUnit($unit, '2026-06-10', '2026-06-13');
    Lodgekit::performReservationAction($reservation, ReservationActionType::Cancel);
    claimNights($unit, '2026-06-11');

    expect(refusalOf(fn () => Lodgekit::performReservationAction($reservation, ReservationActionType::Reopen)))->toBe(takenOn($unit, '11 Jun 2026'))
        ->and($reservation->fresh()->status)->toBe(ReservationStatus::Cancelled);
});

it('refuses to undo a check-out when a night it would restore was claimed', function () {
    todayIsJuneTenth();
    $unit = Unit::factory()->create();
    $reservation = bookUnit($unit, '2026-06-08', '2026-06-13');
    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckIn);
    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut);
    claimNights($unit, '2026-06-11');

    expect(refusalOf(fn () => Lodgekit::performReservationAction($reservation, ReservationActionType::UndoCheckOut)))->toBe(takenOn($unit, '11 Jun 2026'))
        ->and($reservation->fresh()->status)->toBe(ReservationStatus::CheckedOut);
});

it('refuses an early check-in onto a claimed night', function () {
    todayIsJuneTenth();
    $unit = Unit::factory()->create();
    $reservation = bookUnit($unit, '2026-06-12', '2026-06-14');
    claimNights($unit, '2026-06-10');

    expect(refusalOf(fn () => Lodgekit::performReservationAction($reservation, ReservationActionType::CheckIn)))->toBe(takenOn($unit, '10 Jun 2026'))
        ->and($reservation->fresh()->arrival_date->toDateString())->toBe('2026-06-12');
});

/**
 * A night claimed after the pre-check: the row appears once the reservation is written, and is still there after
 * the losing transaction has rolled back, as the winner's committed row would be.
 */
function claimNightAfterPreCheck(string $reservationEvent, Unit $unit, string $night): void
{
    Event::listen("eloquent.{$reservationEvent}: " . Reservation::class, fn () => claimNights($unit, $night));
    Event::listen(TransactionRolledBack::class, fn () => claimNights($unit, $night));
}

it('names the claimed nights when a new reservation loses the race for them', function () {
    $unit = Unit::factory()->create();
    claimNightAfterPreCheck('created', $unit, '2026-06-02');

    expect(refusalOf(fn () => bookUnit($unit, '2026-06-01', '2026-06-04')))->toBe(takenOn($unit, '2 Jun 2026'))
        ->and(Reservation::query()->count())->toBe(0);
});

it('names the claimed nights when an edit loses the race for them', function () {
    $unit = Unit::factory()->create();
    $reservation = bookUnit($unit, '2026-06-01', '2026-06-03');
    claimNightAfterPreCheck('updated', $unit, '2026-06-04');

    expect(refusalOf(fn () => Lodgekit::updateReservation($reservation, ['departure_date' => '2026-06-06'])))->toBe(takenOn($unit, '4 Jun 2026'))
        ->and($reservation->fresh()->departure_date->toDateString())->toBe('2026-06-03');
});

it('names the claimed nights when a reservation action loses the race for them', function () {
    todayIsJuneTenth();
    $unit = Unit::factory()->create();
    $reservation = bookUnit($unit, '2026-06-10', '2026-06-13');
    Lodgekit::performReservationAction($reservation, ReservationActionType::Cancel);
    claimNightAfterPreCheck('updated', $unit, '2026-06-11');

    expect(refusalOf(fn () => Lodgekit::performReservationAction($reservation, ReservationActionType::Reopen)))->toBe(takenOn($unit, '11 Jun 2026'))
        ->and($reservation->fresh()->status)->toBe(ReservationStatus::Cancelled);
});

it('stops offering the reservation its own unit on the edit form when a new night is claimed', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(TestUser::make());

    $unit = Unit::factory()->create(['name' => 'Own']);
    $reservation = bookUnit($unit, '2026-06-01', '2026-06-03');
    claimNights($unit, '2026-06-04');

    livewire(EditReservation::class, ['record' => $reservation->getKey()])
        ->assertFormFieldExists('unit_id', fn (Select $field): bool => $field->getOptions() === [$unit->id => 'Own'])
        ->fillForm(['departure_date' => '2026-06-06'])
        ->assertFormFieldExists('unit_id', fn (Select $field): bool => $field->getOptions() === []);
});

it('counts only nights claimed by reservations as occupied, keeping the unit on sale', function () {
    [$claimed, $booked] = Unit::factory()->count(2)->create();
    claimNights($claimed, '2026-06-02');
    bookUnit($booked, '2026-06-02', '2026-06-03');

    $occupancy = Lodgekit::availability()->occupancy('2026-06-02');

    expect($occupancy->occupied)->toBe(1)
        ->and($occupancy->sellable)->toBe(2);
});

it('refuses to delete a unit with a claimed night, saying why', function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(TestUser::make());

    $unit = Unit::factory()->create();
    claimNights($unit, '2026-06-02');
    $reason = __('lodgekit::unit.notifications.cannot_delete_with_claimed_nights');

    livewire(ListUnits::class)
        ->assertTableActionDisabled('delete', $unit)
        ->callTableBulkAction('delete', [$unit])
        ->assertNotified($reason);

    livewire(EditUnit::class, ['record' => $unit->getKey()])
        ->assertActionDisabled('delete');

    expect(UnitResource::deleteAction()->record($unit)->getTooltip())->toBe($reason)
        ->and($unit->fresh())->not->toBeNull();
});

it('does not call a unit free on a claimed night', function () {
    $unit = Unit::factory()->create();
    claimNights($unit, '2026-06-02');

    expect(Lodgekit::availability()->isUnitFree($unit, '2026-06-01', '2026-06-04'))->toBeFalse()
        ->and(Lodgekit::availability()->isUnitFree($unit, '2026-06-03', '2026-06-04'))->toBeTrue()
        ->and(Lodgekit::availability()->isUnitFree($unit, '2026-06-01', '2026-06-02'))->toBeTrue()
        ->and(Lodgekit::availability()->isUnitFree($unit, '2026-06-01', '2026-06-04', ignore: 1))->toBeFalse()
        ->and(Lodgekit::availability()->freeUnits($unit->room_type_id, '2026-06-01', '2026-06-04', 1))->toHaveCount(0);
});
