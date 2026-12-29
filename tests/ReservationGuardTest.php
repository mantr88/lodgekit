<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Validation\ValidationException;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Exceptions\ReferenceUnavailable;
use Lodgekit\Exceptions\UnitNotAvailable;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;

// DB-sensitive: transactions, row locks and unique-index races are proven on
// SQLite, MySQL and Postgres in CI (ADR-0003).
pest()->group('db-sensitive');

beforeEach(function () {
    Lodgekit::createProperty([
        'name' => 'Villa Rosa',
        'timezone' => 'Europe/Kyiv',
        'currency' => 'UAH',
        'check_in_hour' => 14,
        'check_out_hour' => 12,
    ]);
});

it('refuses departure date not after arrival date', function (string $arrival, string $departure) {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    try {
        Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'guest_id' => $guest->id,
            'arrival_date' => $arrival,
            'departure_date' => $departure,
        ]);
        $this->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('departure_date')
            ->and($e->errors()['departure_date'][0])->toBe((string) __('lodgekit::reservation.departure_must_be_after_arrival'));
    }
})->with([
    'same date' => ['2026-06-01', '2026-06-01'],
    'departure before arrival' => ['2026-06-05', '2026-06-04'],
]);

it('refuses adults above max adults', function () {
    $roomType = RoomType::factory()->create(['max_adults' => 2, 'max_occupancy' => 4]);
    $unit = Unit::factory()->create(['name' => '201', 'room_type_id' => $roomType->id]);
    $guest = Guest::factory()->create();

    try {
        Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'guest_id' => $guest->id,
            'arrival_date' => '2026-06-01',
            'departure_date' => '2026-06-03',
            'adults' => 3,
            'children' => 0,
        ]);
        $this->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('adults')
            ->and($e->errors()['adults'][0])->toBe('Unit 201 (Standard Double) takes at most 2 adults.');
    }
});

it('refuses adults below 1', function () {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    try {
        Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'guest_id' => $guest->id,
            'arrival_date' => '2026-06-01',
            'departure_date' => '2026-06-03',
            'adults' => 0,
        ]);
        $this->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('adults')
            ->and($e->errors()['adults'][0])->toBe((string) __('lodgekit::reservation.adults_min'));
    }
});

it('refuses adults plus children above max occupancy', function () {
    $roomType = RoomType::factory()->create(['max_adults' => 3, 'max_occupancy' => 3]);
    $unit = Unit::factory()->create(['name' => '201', 'room_type_id' => $roomType->id]);
    $guest = Guest::factory()->create();

    try {
        Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'guest_id' => $guest->id,
            'arrival_date' => '2026-06-01',
            'departure_date' => '2026-06-03',
            'adults' => 2,
            'children' => 2, // total 4 > 3
        ]);
        $this->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('children')
            ->and($e->errors()['children'][0])->toBe('Unit 201 (Standard Double) takes at most 3 guests.');
    }
});

it('refuses booking a withdrawn unit', function () {
    $unit = Unit::factory()->withdrawn()->create();
    $guest = Guest::factory()->create();

    try {
        Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'guest_id' => $guest->id,
            'arrival_date' => '2026-06-01',
            'departure_date' => '2026-06-03',
        ]);
        $this->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('unit_id')
            ->and($e->errors()['unit_id'][0])->toBe((string) __('lodgekit::reservation.unit_withdrawn'));
    }
});

it('populates reservation_nights in ascending order matching reservation dates', function () {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    $res = Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-14', // 4 nights: 10, 11, 12, 13
    ]);

    $nightRows = ReservationNight::query()
        ->where('reservation_id', $res->id)
        ->orderBy('night')
        ->get();

    expect($nightRows)->toHaveCount(4)
        ->and($nightRows->pluck('night')->map(fn (CarbonImmutable $d) => $d->toDateString())->all())->toBe([
            '2026-06-10',
            '2026-06-11',
            '2026-06-12',
            '2026-06-13',
        ])
        ->and($nightRows->pluck('unit_id')->unique()->all())->toBe([$unit->id]);
});

it('refuses any night overlapping a reservation in an occupying status', function (ReservationStatus $status) {
    $unit = Unit::factory()->create();
    $guest1 = Guest::factory()->create();
    $guest2 = Guest::factory()->create();

    $existing = Reservation::factory()->create([
        'unit_id' => $unit->id,
        'guest_id' => $guest1->id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-15',
        'status' => $status,
    ]);

    // Partial overlap (June 12 to June 16)
    try {
        Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'guest_id' => $guest2->id,
            'arrival_date' => '2026-06-12',
            'departure_date' => '2026-06-16',
        ]);
        $this->fail('Expected UnitNotAvailable was not thrown.');
    } catch (UnitNotAvailable $e) {
        expect($e->errors())->toHaveKey('unit_id')
            ->and($e->errors()['unit_id'][0])->toBe((string) __('lodgekit::reservation.unit_not_available_with_conflict', [
                'the_unit' => "Unit {$unit->name} ({$unit->roomType->name})",
                'reference' => $existing->reference,
                'nights' => '12 Jun 2026 – 14 Jun 2026',
            ]));
    }

    // Exact overlap (June 10 to June 15)
    try {
        Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'guest_id' => $guest2->id,
            'arrival_date' => '2026-06-10',
            'departure_date' => '2026-06-15',
        ]);
        $this->fail('Expected UnitNotAvailable was not thrown.');
    } catch (UnitNotAvailable $e) {
        expect($e->errors())->toHaveKey('unit_id')
            ->and($e->errors()['unit_id'][0])->toBe((string) __('lodgekit::reservation.unit_not_available_with_conflict', [
                'the_unit' => "Unit {$unit->name} ({$unit->roomType->name})",
                'reference' => $existing->reference,
                'nights' => '10 Jun 2026 – 14 Jun 2026',
            ]));
    }

    // Inside overlap (June 11 to June 13)
    try {
        Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'guest_id' => $guest2->id,
            'arrival_date' => '2026-06-11',
            'departure_date' => '2026-06-13',
        ]);
        $this->fail('Expected UnitNotAvailable was not thrown.');
    } catch (UnitNotAvailable $e) {
        expect($e->errors())->toHaveKey('unit_id')
            ->and($e->errors()['unit_id'][0])->toBe((string) __('lodgekit::reservation.unit_not_available_with_conflict', [
                'the_unit' => "Unit {$unit->name} ({$unit->roomType->name})",
                'reference' => $existing->reference,
                'nights' => '11 Jun 2026 – 12 Jun 2026',
            ]));
    }
})->with([
    [ReservationStatus::Pending],
    [ReservationStatus::Confirmed],
    [ReservationStatus::CheckedIn],
    [ReservationStatus::CheckedOut],
]);

it('does not conflict when one reservations departure date equals anothers arrival date', function () {
    $unit = Unit::factory()->create();
    $guest1 = Guest::factory()->create();
    $guest2 = Guest::factory()->create();

    $first = Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest1->id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-15', // nights: 10, 11, 12, 13, 14
    ]);

    // Back-to-back: starts on June 15 (departure of first reservation)
    $second = Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest2->id,
        'arrival_date' => '2026-06-15',
        'departure_date' => '2026-06-20', // nights: 15, 16, 17, 18, 19
    ]);

    expect($first)->toBeInstanceOf(Reservation::class)
        ->and($second)->toBeInstanceOf(Reservation::class)
        ->and(Reservation::count())->toBe(2);
});

it('does not conflict with Cancelled or No-show reservations', function (ReservationStatus $status) {
    $unit = Unit::factory()->create();
    $guest1 = Guest::factory()->create();
    $guest2 = Guest::factory()->create();

    $first = Reservation::factory()->create([
        'unit_id' => $unit->id,
        'guest_id' => $guest1->id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-15',
        'status' => $status,
    ]);

    expect(ReservationNight::where('reservation_id', $first->id)->count())->toBe(0);

    $second = Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest2->id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-15',
    ]);

    expect($second)->toBeInstanceOf(Reservation::class)
        ->and(Reservation::count())->toBe(2);
})->with([
    [ReservationStatus::Cancelled],
    [ReservationStatus::NoShow],
]);

it('refuses children below 0', function () {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    try {
        Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'guest_id' => $guest->id,
            'arrival_date' => '2026-06-01',
            'departure_date' => '2026-06-03',
            'adults' => 1,
            'children' => -1,
        ]);
        $this->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('children');
    }
});

it('refuses creation when unit is missing', function () {
    $guest = Guest::factory()->create();

    try {
        Lodgekit::createReservation([
            'guest_id' => $guest->id,
            'arrival_date' => '2026-06-01',
            'departure_date' => '2026-06-03',
        ]);
        $this->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('unit_id');
    }
});

it('refuses creation when guest is missing', function () {
    $unit = Unit::factory()->create();

    try {
        Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'arrival_date' => '2026-06-01',
            'departure_date' => '2026-06-03',
        ]);
        $this->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('guest_id');
    }
});

it('refuses creating a reservation with an invalid status or statuses other than pending or confirmed', function ($status) {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    try {
        Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'guest_id' => $guest->id,
            'arrival_date' => '2026-06-10',
            'departure_date' => '2026-06-15',
            'status' => $status,
        ]);
        $this->fail('Expected ValidationException was not thrown.');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('status');
    }
})->with([
    'checked_in',
    'checked_out',
    'cancelled',
    'no_show',
    'invalid_status',
    ReservationStatus::CheckedIn,
    ReservationStatus::Cancelled,
]);

it('retries when reference unique index is violated and creates successfully with a new code on subsequent attempt', function () {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    $collided = false;
    $firstReference = null;
    $callback = function (Reservation $reservation) use (&$collided, &$firstReference, $unit, $guest) {
        if (! $collided) {
            $collided = true;
            $firstReference = $reservation->reference;
            DB::table('reservations')->insert([
                'unit_id' => $unit->id,
                'guest_id' => $guest->id,
                'arrival_date' => '2026-07-01',
                'departure_date' => '2026-07-03',
                'adults' => 1,
                'children' => 0,
                'nightly_rate' => 100000,
                'status' => 'pending',
                'reference' => $reservation->reference,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    };

    Event::listen('eloquent.creating: ' . Reservation::class, $callback);

    try {
        $reservation = Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'guest_id' => $guest->id,
            'arrival_date' => '2026-06-10',
            'departure_date' => '2026-06-15',
        ]);

        expect($collided)->toBeTrue()
            ->and($reservation)->toBeInstanceOf(Reservation::class)
            ->and($reservation->reference)->not->toBe($firstReference)
            ->and(Reservation::count())->toBe(1);
    } finally {
        Event::forget('eloquent.creating: ' . Reservation::class);
    }
});

it('throws an exception after 5 consecutive reference collisions', function () {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    $callback = function (Reservation $reservation) use ($unit, $guest) {
        DB::table('reservations')->insert([
            'unit_id' => $unit->id,
            'guest_id' => $guest->id,
            'arrival_date' => '2026-07-01',
            'departure_date' => '2026-07-03',
            'adults' => 1,
            'children' => 0,
            'nightly_rate' => 100000,
            'status' => 'pending',
            'reference' => $reservation->reference,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    };

    Event::listen('eloquent.creating: ' . Reservation::class, $callback);

    try {
        expect(function () use ($unit, $guest) {
            Lodgekit::createReservation([
                'unit_id' => $unit->id,
                'guest_id' => $guest->id,
                'arrival_date' => '2026-06-10',
                'departure_date' => '2026-06-15',
            ]);
        })->toThrow(ReferenceUnavailable::class, 'Failed to generate a unique reservation reference after 5 attempts.');
    } finally {
        Event::forget('eloquent.creating: ' . Reservation::class);
    }
});

it('fails with UnitNotAvailable and reports conflicting reservation and nights when losing a race on reservation_nights', function () {
    $unit = Unit::factory()->create();
    $guest1 = Guest::factory()->create();
    $guest2 = Guest::factory()->create();

    $conflictingReservation = Reservation::factory()->create([
        'unit_id' => $unit->id,
        'guest_id' => $guest1->id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-12',
        'status' => ReservationStatus::Cancelled,
    ]);

    $initialReservationCount = Reservation::count();
    $attempts = 0;

    Event::listen('eloquent.creating: ' . Reservation::class, function () use (&$attempts) {
        $attempts++;
    });

    Event::listen('eloquent.created: ' . Reservation::class, function () use ($conflictingReservation, $unit) {
        DB::table('reservation_nights')->insert([
            'reservation_id' => $conflictingReservation->id,
            'unit_id' => $unit->id,
            'night' => '2026-06-10',
        ]);
    });

    Event::listen(TransactionRolledBack::class, function () use ($conflictingReservation, $unit) {
        DB::table('reservation_nights')->insert([
            'reservation_id' => $conflictingReservation->id,
            'unit_id' => $unit->id,
            'night' => '2026-06-10',
        ]);
    });

    try {
        Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'guest_id' => $guest2->id,
            'arrival_date' => '2026-06-10',
            'departure_date' => '2026-06-12',
        ]);
        $this->fail('Expected UnitNotAvailable was not thrown.');
    } catch (UnitNotAvailable $e) {
        expect($attempts)->toBe(1)
            ->and(Reservation::count())->toBe($initialReservationCount)
            ->and($e->errors())->toHaveKey('unit_id')
            ->and($e->errors()['unit_id'][0])->toContain($conflictingReservation->reference)
            ->and($e->errors()['unit_id'][0])->toContain('10 Jun 2026');
    } finally {
        Event::forget('eloquent.creating: ' . Reservation::class);
        Event::forget('eloquent.created: ' . Reservation::class);
        Event::forget(TransactionRolledBack::class);
    }
});
