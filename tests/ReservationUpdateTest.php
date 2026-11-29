<?php

use Illuminate\Validation\ValidationException;
use Lodgekit\AvailabilityService;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Exceptions\UnitNotAvailable;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;

// DB-sensitive: transactions, row locks and unique-index races are proven on
// SQLite, MySQL and Postgres in CI (ADR-0003).
pest()->group('db-sensitive');

beforeEach(function () {
    createTestProperty();
});

/**
 * @return list<string>
 */
function nightRows(Reservation $reservation): array
{
    return ReservationNight::query()
        ->where('reservation_id', $reservation->id)
        ->orderBy('night')
        ->pluck('night')
        ->map(fn ($night) => $night->toDateString())
        ->all();
}

function reservationOn(Unit $unit, string $arrival, string $departure, ReservationStatus $status = ReservationStatus::Confirmed): Reservation
{
    return Reservation::factory()->status($status)->create([
        'unit_id' => $unit->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
    ]);
}

it('changes dates, party size and nightly rate and rewrites the night rows', function () {
    $roomType = RoomType::factory()->create(['max_adults' => 3, 'max_occupancy' => 4]);
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $reservation = reservationOn($unit, '2026-06-01', '2026-06-03');

    $updated = Lodgekit::updateReservation($reservation, [
        'arrival_date' => '2026-06-02',
        'departure_date' => '2026-06-06',
        'adults' => 2,
        'children' => 1,
        'nightly_rate' => 250000,
    ]);

    $fresh = $updated->fresh();

    expect($fresh->arrival_date->toDateString())->toBe('2026-06-02')
        ->and($fresh->departure_date->toDateString())->toBe('2026-06-06')
        ->and($fresh->adults)->toBe(2)
        ->and($fresh->children)->toBe(1)
        ->and($fresh->nightly_rate)->toBe(250000)
        ->and($fresh->total)->toBe(1000000)
        ->and(nightRows($reservation))->toBe(['2026-06-02', '2026-06-03', '2026-06-04', '2026-06-05']);
});

it('keeps the reference and the status', function () {
    $reservation = reservationOn(Unit::factory()->create(), '2026-06-01', '2026-06-03', ReservationStatus::Pending);
    $reference = $reservation->reference;

    Lodgekit::updateReservation($reservation, [
        'nightly_rate' => 0,
        'reference' => 'ZZZZZZ',
        'status' => ReservationStatus::Cancelled,
    ]);

    expect($reservation->fresh())
        ->reference->toBe($reference)
        ->status->toBe(ReservationStatus::Pending)
        ->nightly_rate->toBe(0);
});

it('moves a reservation to another free unit', function () {
    $roomType = RoomType::factory()->create();
    $from = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $to = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $reservation = reservationOn($from, '2026-06-01', '2026-06-03');

    Lodgekit::updateReservation($reservation, ['unit_id' => $to->id]);

    expect($reservation->fresh()->unit_id)->toBe($to->id)
        ->and(ReservationNight::query()->where('unit_id', $from->id)->count())->toBe(0)
        ->and(ReservationNight::query()->where('unit_id', $to->id)->count())->toBe(2);
});

it('lets a stay be extended over its own nights', function () {
    $unit = Unit::factory()->create();
    $reservation = reservationOn($unit, '2026-06-01', '2026-06-03');

    Lodgekit::updateReservation($reservation, ['departure_date' => '2026-06-05']);

    expect(nightRows($reservation))->toBe(['2026-06-01', '2026-06-02', '2026-06-03', '2026-06-04']);
});

it('allows back-to-back stays on one unit', function () {
    $unit = Unit::factory()->create();
    reservationOn($unit, '2026-06-05', '2026-06-08');
    $reservation = reservationOn($unit, '2026-06-01', '2026-06-03');

    Lodgekit::updateReservation($reservation, ['departure_date' => '2026-06-05']);

    expect(nightRows($reservation))->toHaveCount(4);
});

it('refuses dates that overlap another reservation and leaves everything unchanged', function () {
    $unit = Unit::factory()->create();
    $other = reservationOn($unit, '2026-06-05', '2026-06-08');
    $reservation = reservationOn($unit, '2026-06-01', '2026-06-03');

    try {
        Lodgekit::updateReservation($reservation, ['departure_date' => '2026-06-06', 'nightly_rate' => 1]);
        $this->fail('Expected UnitNotAvailable was not thrown.');
    } catch (UnitNotAvailable $e) {
        expect($e->errors()['unit_id'][0])->toContain($other->reference);
    }

    $fresh = $reservation->fresh();

    expect($fresh->departure_date->toDateString())->toBe('2026-06-03')
        ->and($fresh->nightly_rate)->not->toBe(1)
        ->and(nightRows($reservation))->toBe(['2026-06-01', '2026-06-02']);
});

it('refuses moving onto an occupied unit', function () {
    $roomType = RoomType::factory()->create();
    $busy = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $own = Unit::factory()->create(['room_type_id' => $roomType->id]);
    reservationOn($busy, '2026-06-02', '2026-06-04');
    $reservation = reservationOn($own, '2026-06-01', '2026-06-03');

    expect(fn () => Lodgekit::updateReservation($reservation, ['unit_id' => $busy->id]))
        ->toThrow(UnitNotAvailable::class);

    expect($reservation->fresh()->unit_id)->toBe($own->id)
        ->and(nightRows($reservation))->toBe(['2026-06-01', '2026-06-02']);
});

it('turns a lost race into the same refusal and rolls the edit back', function () {
    $unit = Unit::factory()->create();
    $winner = reservationOn($unit, '2026-06-05', '2026-06-08');
    $reservation = reservationOn($unit, '2026-06-01', '2026-06-03');

    // The friendly pre-check sees nothing, as if the winner had committed a moment later; the unique index decides.
    app()->instance(AvailabilityService::class, new class extends AvailabilityService
    {
        public function findConflictingReservation($unit, $arrival, $departure, $ignore = null): ?Reservation
        {
            return null;
        }
    });

    try {
        Lodgekit::updateReservation($reservation, ['departure_date' => '2026-06-06']);
        $this->fail('Expected UnitNotAvailable was not thrown.');
    } catch (UnitNotAvailable $e) {
        expect($e->errors()['unit_id'][0])->toContain($winner->reference);
    }

    expect($reservation->fresh()->departure_date->toDateString())->toBe('2026-06-03')
        ->and(nightRows($reservation))->toBe(['2026-06-01', '2026-06-02']);
});

it('writes no night rows when editing a cancelled reservation', function () {
    $unit = Unit::factory()->create();
    $other = reservationOn($unit, '2026-06-01', '2026-06-03');
    $cancelled = reservationOn($unit, '2026-06-10', '2026-06-12', ReservationStatus::Cancelled);

    Lodgekit::updateReservation($cancelled, ['arrival_date' => '2026-06-01', 'departure_date' => '2026-06-03']);

    expect($cancelled->fresh()->arrival_date->toDateString())->toBe('2026-06-01')
        ->and(nightRows($cancelled))->toBe([])
        ->and(nightRows($other))->toHaveCount(2);
});

it('refuses party sizes beyond the room type limits', function () {
    $roomType = RoomType::factory()->create(['max_adults' => 2, 'max_occupancy' => 3]);
    $reservation = reservationOn(Unit::factory()->create(['room_type_id' => $roomType->id]), '2026-06-01', '2026-06-03');

    expect(fn () => Lodgekit::updateReservation($reservation, ['adults' => 3]))->toThrow(ValidationException::class)
        ->and(fn () => Lodgekit::updateReservation($reservation, ['adults' => 2, 'children' => 2]))->toThrow(ValidationException::class);
});

it('refuses a negative nightly rate and dates in the wrong order', function () {
    $reservation = reservationOn(Unit::factory()->create(), '2026-06-01', '2026-06-03');

    expect(fn () => Lodgekit::updateReservation($reservation, ['nightly_rate' => -1]))->toThrow(ValidationException::class)
        ->and(fn () => Lodgekit::updateReservation($reservation, ['departure_date' => '2026-06-01']))->toThrow(ValidationException::class);
});

it('keeps a reservation on a withdrawn unit editable but refuses moving onto one', function () {
    $roomType = RoomType::factory()->create();
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $reservation = reservationOn($unit, '2026-06-01', '2026-06-03');
    $unit->withdraw();

    Lodgekit::updateReservation($reservation, ['nightly_rate' => 5000]);

    expect($reservation->fresh()->nightly_rate)->toBe(5000);

    $free = Unit::factory()->withdrawn()->create(['room_type_id' => $roomType->id]);
    $other = reservationOn(Unit::factory()->create(['room_type_id' => $roomType->id]), '2026-07-01', '2026-07-03');

    expect(fn () => Lodgekit::updateReservation($other, ['unit_id' => $free->id]))->toThrow(ValidationException::class);
});

it('writes the nights of a stay that crosses a month boundary', function () {
    $unit = Unit::factory()->create();
    $reservation = reservationOn($unit, '2026-06-01', '2026-06-03');

    Lodgekit::updateReservation($reservation, ['arrival_date' => '2026-06-30', 'departure_date' => '2026-07-02']);

    expect(nightRows($reservation))->toBe(['2026-06-30', '2026-07-01']);
});
