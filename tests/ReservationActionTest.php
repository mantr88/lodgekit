<?php

use Carbon\CarbonImmutable;
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Exceptions\ReservationActionNotAllowed;
use Lodgekit\Exceptions\UnitNotAvailable;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationAction;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\Unit;
use Lodgekit\Tests\Support\CustomReservationAction;
use Lodgekit\Tests\Support\FailingReservationAction;
use Lodgekit\Tests\Support\TestUser;

// DB-sensitive: transactions, row locks and unique-index races are proven on
// SQLite, MySQL and Postgres in CI (ADR-0003).
pest()->group('db-sensitive');

beforeEach(function () {
    createTestProperty();

    // 2026-06-10 in the property's time zone (Europe/Kyiv). Frozen as a UTC instant: older Carbon gives the
    // models' dates the time zone of the frozen time instead of the application's.
    $this->travelTo(CarbonImmutable::parse('2026-06-10 09:00:00', 'Europe/Kyiv')->utc());
});

function stay(ReservationStatus $status, string $arrival = '2026-06-10', string $departure = '2026-06-13', array $attributes = []): Reservation
{
    return Reservation::factory()->status($status)->create([
        'arrival_date' => $arrival,
        'departure_date' => $departure,
        ...$attributes,
    ]);
}

/**
 * @return list<string>
 */
function nightsOf(Reservation $reservation): array
{
    return ReservationNight::query()
        ->where('reservation_id', $reservation->id)
        ->orderBy('night')
        ->get()
        ->map(fn (ReservationNight $night): string => $night->night->toDateString())
        ->all();
}

// Transitions

it('moves a reservation along its stay through reservation actions', function () {
    $reservation = stay(ReservationStatus::Pending);

    Lodgekit::performReservationAction($reservation, ReservationActionType::Confirm);
    expect($reservation->status)->toBe(ReservationStatus::Confirmed);

    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckIn);
    expect($reservation->status)->toBe(ReservationStatus::CheckedIn);

    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut);
    expect($reservation->fresh()->status)->toBe(ReservationStatus::CheckedOut)
        ->and(nightsOf($reservation))->toBe(['2026-06-10']);
});

it('checks a pending reservation in without confirming it first', function () {
    $reservation = stay(ReservationStatus::Pending);

    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckIn);

    expect($reservation->fresh()->status)->toBe(ReservationStatus::CheckedIn);
});

it('cancels a pending or confirmed reservation and releases its nights', function (ReservationStatus $status) {
    $reservation = stay($status);

    Lodgekit::performReservationAction($reservation, ReservationActionType::Cancel);

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Cancelled)
        ->and(nightsOf($reservation))->toBe([])
        ->and(Lodgekit::availability()->isUnitFree($reservation->unit_id, '2026-06-10', '2026-06-13'))->toBeTrue();
})->with([ReservationStatus::Pending, ReservationStatus::Confirmed]);

it('marks a no-show on the arrival date and releases the nights', function () {
    $reservation = stay(ReservationStatus::Confirmed);

    Lodgekit::performReservationAction($reservation, ReservationActionType::MarkNoShow);

    expect($reservation->fresh()->status)->toBe(ReservationStatus::NoShow)
        ->and(nightsOf($reservation))->toBe([]);
});

it('marks a no-show after the arrival date', function () {
    $reservation = stay(ReservationStatus::Pending, '2026-06-08', '2026-06-11');

    Lodgekit::performReservationAction($reservation, ReservationActionType::MarkNoShow);

    expect($reservation->fresh()->status)->toBe(ReservationStatus::NoShow);
});

it('refuses a no-show before the arrival date', function () {
    $reservation = stay(ReservationStatus::Confirmed, '2026-06-11', '2026-06-13');

    expect(Lodgekit::reservationActions()->can($reservation, ReservationActionType::MarkNoShow))->toBeFalse();

    Lodgekit::performReservationAction($reservation, ReservationActionType::MarkNoShow);
})->throws(ReservationActionNotAllowed::class);

it('computes today in the property time zone when marking a no-show', function () {
    // 23:30 UTC on 10 June is already 11 June in Kyiv
    $this->travelTo(CarbonImmutable::parse('2026-06-10 23:30:00', 'UTC'));
    $reservation = stay(ReservationStatus::Confirmed, '2026-06-11', '2026-06-13');

    Lodgekit::performReservationAction($reservation, ReservationActionType::MarkNoShow);

    expect($reservation->fresh()->status)->toBe(ReservationStatus::NoShow);
});

it('refuses every transition that is not a reservation action, in the domain', function () {
    $allowed = [
        ReservationStatus::Pending->value => ['confirm', 'check_in', 'cancel', 'mark_no_show'],
        ReservationStatus::Confirmed->value => ['check_in', 'cancel', 'mark_no_show'],
        ReservationStatus::CheckedIn->value => ['check_out'],
        ReservationStatus::CheckedOut->value => [],
        ReservationStatus::Cancelled->value => ['reopen'],
        ReservationStatus::NoShow->value => ['reopen'],
    ];

    foreach (ReservationStatus::cases() as $status) {
        foreach (ReservationActionType::cases() as $action) {
            if (in_array($action->value, $allowed[$status->value], true)) {
                continue;
            }

            $reservation = stay($status);

            expect(fn () => Lodgekit::performReservationAction($reservation, $action))
                ->toThrow(ReservationActionNotAllowed::class);

            expect($reservation->fresh()->status)->toBe($status)
                ->and(ReservationAction::query()->where('reservation_id', $reservation->id)->count())->toBe(0);
        }
    }
});

it('lists the actions allowed for a reservation', function () {
    $service = Lodgekit::reservationActions();

    expect($service->allowed(stay(ReservationStatus::Pending)))->toBe([
        ReservationActionType::Confirm,
        ReservationActionType::CheckIn,
        ReservationActionType::Cancel,
        ReservationActionType::MarkNoShow,
    ])
        ->and($service->allowed(stay(ReservationStatus::CheckedIn)))->toBe([ReservationActionType::CheckOut])
        ->and($service->allowed(stay(ReservationStatus::Cancelled)))->toBe([ReservationActionType::Reopen]);
});

it('refuses an action on a stale reservation whose status has already changed', function () {
    $reservation = stay(ReservationStatus::Pending);
    $stale = Reservation::query()->findOrFail($reservation->id);

    Lodgekit::performReservationAction($reservation, ReservationActionType::Cancel);

    Lodgekit::performReservationAction($stale, ReservationActionType::Confirm);
})->throws(ReservationActionNotAllowed::class);

// Reopen

it('reopens a cancelled or no-show reservation as confirmed and claims its nights again', function (ReservationStatus $status) {
    $reservation = stay($status);

    Lodgekit::performReservationAction($reservation, ReservationActionType::Reopen);

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and(nightsOf($reservation))->toBe(['2026-06-10', '2026-06-11', '2026-06-12']);
})->with([ReservationStatus::Cancelled, ReservationStatus::NoShow]);

it('refuses to reopen a reservation whose nights were taken meanwhile', function () {
    $reservation = stay(ReservationStatus::Cancelled);
    Reservation::factory()->create([
        'unit_id' => $reservation->unit_id,
        'arrival_date' => '2026-06-12',
        'departure_date' => '2026-06-14',
    ]);

    expect(fn () => Lodgekit::performReservationAction($reservation, ReservationActionType::Reopen))
        ->toThrow(UnitNotAvailable::class);

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Cancelled)
        ->and(nightsOf($reservation))->toBe([])
        ->and(ReservationAction::query()->count())->toBe(0);
});

// Early check-in

it('moves the arrival date to today on an early check-in', function () {
    $reservation = stay(ReservationStatus::Confirmed, '2026-06-12', '2026-06-14');

    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckIn);

    expect($reservation->fresh())
        ->status->toBe(ReservationStatus::CheckedIn)
        ->arrival_date->toDateString()->toBe('2026-06-10')
        ->departure_date->toDateString()->toBe('2026-06-14')
        ->and(nightsOf($reservation))->toBe(['2026-06-10', '2026-06-11', '2026-06-12', '2026-06-13']);
});

it('refuses an early check-in onto nights that are taken', function () {
    $reservation = stay(ReservationStatus::Confirmed, '2026-06-12', '2026-06-14');
    Reservation::factory()->create([
        'unit_id' => $reservation->unit_id,
        'arrival_date' => '2026-06-09',
        'departure_date' => '2026-06-11',
    ]);

    expect(fn () => Lodgekit::performReservationAction($reservation, ReservationActionType::CheckIn))
        ->toThrow(UnitNotAvailable::class);

    expect($reservation->fresh())
        ->status->toBe(ReservationStatus::Confirmed)
        ->arrival_date->toDateString()->toBe('2026-06-12')
        ->and(nightsOf($reservation))->toBe(['2026-06-12', '2026-06-13'])
        ->and(ReservationAction::query()->count())->toBe(0);
});

it('keeps the arrival date on a late check-in', function () {
    $reservation = stay(ReservationStatus::Confirmed, '2026-06-08', '2026-06-12');

    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckIn);

    expect($reservation->fresh()->arrival_date->toDateString())->toBe('2026-06-08');
});

// Early check-out and undo

it('sets the departure date to today on an early check-out and keeps the previous one', function () {
    $reservation = stay(ReservationStatus::CheckedIn, '2026-06-08', '2026-06-13');

    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut);

    expect($reservation->fresh())
        ->status->toBe(ReservationStatus::CheckedOut)
        ->departure_date->toDateString()->toBe('2026-06-10')
        ->departure_date_before_checkout->toDateString()->toBe('2026-06-13')
        ->and(nightsOf($reservation))->toBe(['2026-06-08', '2026-06-09']);
});

it('keeps the departure date when the check-out is on time or late', function (string $departure) {
    $reservation = stay(ReservationStatus::CheckedIn, '2026-06-07', $departure);

    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut);

    expect($reservation->fresh())
        ->departure_date->toDateString()->toBe($departure)
        ->departure_date_before_checkout->toBeNull();
})->with(['2026-06-10', '2026-06-09']);

it('never leaves a stay without a night when checking out on the arrival day', function () {
    $reservation = stay(ReservationStatus::CheckedIn, '2026-06-10', '2026-06-13');

    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut);

    expect($reservation->fresh())
        ->departure_date->toDateString()->toBe('2026-06-11')
        ->departure_date_before_checkout->toDateString()->toBe('2026-06-13')
        ->and(nightsOf($reservation))->toBe(['2026-06-10']);
});

it('undoes a check-out on the day it happened and restores the departure date', function () {
    $reservation = stay(ReservationStatus::CheckedIn, '2026-06-08', '2026-06-13');
    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut);

    Lodgekit::performReservationAction($reservation, ReservationActionType::UndoCheckOut);

    expect($reservation->fresh())
        ->status->toBe(ReservationStatus::CheckedIn)
        ->departure_date->toDateString()->toBe('2026-06-13')
        ->departure_date_before_checkout->toBeNull()
        ->and(nightsOf($reservation))->toBe(['2026-06-08', '2026-06-09', '2026-06-10', '2026-06-11', '2026-06-12']);
});

it('undoes an on-time check-out', function () {
    $reservation = stay(ReservationStatus::CheckedIn, '2026-06-08', '2026-06-10');
    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut);

    Lodgekit::performReservationAction($reservation, ReservationActionType::UndoCheckOut);

    expect($reservation->fresh())
        ->status->toBe(ReservationStatus::CheckedIn)
        ->departure_date->toDateString()->toBe('2026-06-10');
});

it('refuses to undo a check-out on a later day', function () {
    $reservation = stay(ReservationStatus::CheckedIn, '2026-06-08', '2026-06-13');
    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut);

    $this->travelTo(CarbonImmutable::parse('2026-06-11 09:00:00', 'Europe/Kyiv'));

    expect(Lodgekit::reservationActions()->can($reservation->fresh(), ReservationActionType::UndoCheckOut))->toBeFalse();

    Lodgekit::performReservationAction($reservation, ReservationActionType::UndoCheckOut);
})->throws(ReservationActionNotAllowed::class);

it('measures the day of the check-out in the property time zone', function () {
    // 20:00 UTC is 23:00 on 10 June in Kyiv
    $this->travelTo(CarbonImmutable::parse('2026-06-10 20:00:00', 'UTC'));
    $reservation = stay(ReservationStatus::CheckedIn, '2026-06-08', '2026-06-13');
    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut);

    // 22:00 UTC is 01:00 on 11 June in Kyiv: the same UTC day, but not the same property day
    $this->travelTo(CarbonImmutable::parse('2026-06-10 22:00:00', 'UTC'));

    expect(Lodgekit::reservationActions()->can($reservation->fresh(), ReservationActionType::UndoCheckOut))->toBeFalse();
});

it('refuses to undo a check-out that has no recorded check-out action', function () {
    $reservation = stay(ReservationStatus::CheckedOut, '2026-06-08', '2026-06-10');

    expect(Lodgekit::reservationActions()->can($reservation, ReservationActionType::UndoCheckOut))->toBeFalse();
});

it('refuses to undo a check-out when the released nights were taken meanwhile', function () {
    $reservation = stay(ReservationStatus::CheckedIn, '2026-06-08', '2026-06-13');
    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut);
    Reservation::factory()->create([
        'unit_id' => $reservation->unit_id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-12',
    ]);

    expect(fn () => Lodgekit::performReservationAction($reservation, ReservationActionType::UndoCheckOut))
        ->toThrow(UnitNotAvailable::class);

    expect($reservation->fresh())
        ->status->toBe(ReservationStatus::CheckedOut)
        ->departure_date->toDateString()->toBe('2026-06-10')
        ->departure_date_before_checkout->toDateString()->toBe('2026-06-13')
        ->and(ReservationAction::query()->where('reservation_id', $reservation->id)->count())->toBe(1);
});

it('keeps the reservation nights equal to its dates through every action', function () {
    $reservation = stay(ReservationStatus::Pending, '2026-06-12', '2026-06-15');
    $actions = [
        ReservationActionType::Confirm,
        ReservationActionType::CheckIn,
        ReservationActionType::CheckOut,
        ReservationActionType::UndoCheckOut,
        ReservationActionType::CheckOut,
    ];

    foreach ($actions as $action) {
        Lodgekit::performReservationAction($reservation, $action);

        $fresh = $reservation->fresh();
        $expected = [];
        for ($day = $fresh->arrival_date; $day->lt($fresh->departure_date); $day = $day->addDay()) {
            $expected[] = $day->toDateString();
        }

        expect(nightsOf($fresh))->toBe($expected);
    }
});

// Action history

it('records who performed which action and when', function () {
    $staff = TestUser::create(['name' => 'John Staff', 'email' => 'john@example.test', 'password' => 'secret']);
    $reservation = stay(ReservationStatus::Pending);

    Lodgekit::performReservationAction($reservation, ReservationActionType::Confirm, $staff);

    $entry = ReservationAction::query()->where('reservation_id', $reservation->id)->sole();

    expect($entry->action)->toBe(ReservationActionType::Confirm)
        ->and($entry->from_status)->toBe(ReservationStatus::Pending)
        ->and($entry->to_status)->toBe(ReservationStatus::Confirmed)
        ->and($entry->staff_type)->toBe($staff->getMorphClass())
        ->and($entry->staff_id)->toBe($staff->id)
        ->and($entry->staff->is($staff))->toBeTrue()
        ->and($entry->performed_at->equalTo(now()))->toBeTrue();
});

it('stores the time in UTC and shows it in the property time zone', function () {
    $reservation = stay(ReservationStatus::Pending);

    Lodgekit::performReservationAction($reservation, ReservationActionType::Confirm);

    $entry = ReservationAction::query()->sole();

    expect($entry->getRawOriginal('performed_at'))->toBe('2026-06-10 06:00:00')
        ->and($entry->performedAtInPropertyTimezone()->format('Y-m-d H:i'))->toBe('2026-06-10 09:00')
        ->and($entry->performedAtInPropertyTimezone()->timezoneName)->toBe('Europe/Kyiv');
});

it('names no staff member for an action performed outside the panel', function () {
    $reservation = stay(ReservationStatus::Pending);

    Lodgekit::performReservationAction($reservation, ReservationActionType::Confirm);

    $entry = ReservationAction::query()->sole();

    expect($entry->staff_type)->toBeNull()
        ->and($entry->staff_id)->toBeNull()
        ->and($entry->staffName())->toBeNull();
});

it('names a staff member the host application later deleted as a deleted user', function () {
    $staff = TestUser::create(['name' => 'John Staff', 'email' => 'john@example.test', 'password' => 'secret']);
    $reservation = stay(ReservationStatus::Pending);
    Lodgekit::performReservationAction($reservation, ReservationActionType::Confirm, $staff);

    expect(ReservationAction::query()->sole()->staffName())->toBe('John Staff');

    $staff->delete();

    expect(ReservationAction::query()->sole()->staffName())->toBe(__('lodgekit::reservation.history.deleted_user'));
});

it('keeps every action in order, repeats included', function () {
    $reservation = stay(ReservationStatus::Confirmed);

    Lodgekit::performReservationAction($reservation, ReservationActionType::Cancel);
    Lodgekit::performReservationAction($reservation, ReservationActionType::Reopen);
    Lodgekit::performReservationAction($reservation, ReservationActionType::Cancel);

    expect($reservation->actions->pluck('action')->all())->toBe([
        ReservationActionType::Cancel,
        ReservationActionType::Reopen,
        ReservationActionType::Cancel,
    ]);
});

it('does not record creation or field edits', function () {
    $reservation = Lodgekit::createReservation([
        'unit_id' => Unit::factory()->create()->id,
        'guest_id' => stay(ReservationStatus::Confirmed)->guest_id,
        'arrival_date' => '2026-07-01',
        'departure_date' => '2026-07-03',
    ]);

    Lodgekit::updateReservation($reservation, ['adults' => 1, 'departure_date' => '2026-07-04']);

    expect(ReservationAction::query()->count())->toBe(0);
});

it('reads the actual check-in and check-out time from the latest matching action', function () {
    $reservation = stay(ReservationStatus::Confirmed, '2026-06-10', '2026-06-13');

    expect($reservation->checkedInAt())->toBeNull()
        ->and($reservation->checkedOutAt())->toBeNull();

    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckIn);
    $this->travelTo(CarbonImmutable::parse('2026-06-10 18:00:00', 'Europe/Kyiv'));
    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut);
    Lodgekit::performReservationAction($reservation, ReservationActionType::UndoCheckOut);
    $this->travelTo(CarbonImmutable::parse('2026-06-10 20:00:00', 'Europe/Kyiv'));
    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut);

    $fresh = $reservation->fresh();

    expect($fresh->checkedInAt()->format('Y-m-d H:i'))->toBe('2026-06-10 09:00')
        ->and($fresh->checkedInAt()->timezoneName)->toBe('Europe/Kyiv')
        ->and($fresh->checkedOutAt()->format('Y-m-d H:i'))->toBe('2026-06-10 20:00');
});

it('refuses to change or delete a recorded action', function () {
    $reservation = stay(ReservationStatus::Pending);
    Lodgekit::performReservationAction($reservation, ReservationActionType::Confirm);

    $entry = ReservationAction::query()->sole();

    expect(function () use ($entry) {
        $entry->action = ReservationActionType::Cancel;
        $entry->save();
    })->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class);
});

it('writes the action and the status change in one transaction', function () {
    config()->set('lodgekit.models.reservation_action', FailingReservationAction::class);
    $reservation = stay(ReservationStatus::Pending);

    expect(fn () => Lodgekit::performReservationAction($reservation, ReservationActionType::Confirm))
        ->toThrow(RuntimeException::class, 'history failed');

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Pending);
});

it('resolves the history model through the model map', function () {
    config()->set('lodgekit.models.reservation_action', CustomReservationAction::class);
    $reservation = stay(ReservationStatus::Pending);

    Lodgekit::performReservationAction($reservation, ReservationActionType::Confirm);

    expect($reservation->actions()->first())->toBeInstanceOf(CustomReservationAction::class);
});
