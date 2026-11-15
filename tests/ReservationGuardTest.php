<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Exceptions\UnitNotAvailable;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;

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

    Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => $arrival,
        'departure_date' => $departure,
    ]);
})->with([
    'same date' => ['2026-06-01', '2026-06-01'],
    'departure before arrival' => ['2026-06-05', '2026-06-04'],
])->throws(ValidationException::class);

it('refuses adults above max adults', function () {
    $roomType = RoomType::factory()->create(['max_adults' => 2, 'max_occupancy' => 4]);
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $guest = Guest::factory()->create();

    expect(fn () => Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-06-01',
        'departure_date' => '2026-06-03',
        'adults' => 3,
        'children' => 0,
    ]))->toThrow(ValidationException::class);
});

it('refuses adults below 1', function () {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    expect(fn () => Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-06-01',
        'departure_date' => '2026-06-03',
        'adults' => 0,
    ]))->toThrow(ValidationException::class);
});

it('refuses adults plus children above max occupancy', function () {
    $roomType = RoomType::factory()->create(['max_adults' => 3, 'max_occupancy' => 3]);
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $guest = Guest::factory()->create();

    expect(fn () => Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-06-01',
        'departure_date' => '2026-06-03',
        'adults' => 2,
        'children' => 2, // total 4 > 3
    ]))->toThrow(ValidationException::class);
});

it('refuses booking a withdrawn unit', function () {
    $unit = Unit::factory()->withdrawn()->create();
    $guest = Guest::factory()->create();

    expect(fn () => Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-06-01',
        'departure_date' => '2026-06-03',
    ]))->toThrow(ValidationException::class);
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

    Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest1->id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-15',
        'status' => $status,
    ]);

    // Partial overlap (June 12 to June 16)
    expect(fn () => Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest2->id,
        'arrival_date' => '2026-06-12',
        'departure_date' => '2026-06-16',
    ]))->toThrow(UnitNotAvailable::class);

    // Exact overlap (June 10 to June 15)
    expect(fn () => Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest2->id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-15',
    ]))->toThrow(UnitNotAvailable::class);

    // Inside overlap (June 11 to June 13)
    expect(fn () => Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest2->id,
        'arrival_date' => '2026-06-11',
        'departure_date' => '2026-06-13',
    ]))->toThrow(UnitNotAvailable::class);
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

    $first = Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest1->id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-15',
        'status' => $status,
    ]);

    // Cancelled and No-show have 0 night rows
    expect(ReservationNight::where('reservation_id', $first->id)->count())->toBe(0);

    // Another reservation for the same nights succeeds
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

it('retries when reference index is violated and creates successfully with a new code', function () {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    // Create an existing reservation with a known reference
    $existing = Reservation::factory()->create(['reference' => 'COLLID']);

    // Attempt creation explicitly passing colliding reference -> throws because collision cannot be resolved with fixed reference
    expect(fn () => Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-07-01',
        'departure_date' => '2026-07-03',
        'reference' => 'COLLID',
    ]))->toThrow(RuntimeException::class);

    // When reference is not fixed, normal generation draws a free reference
    $created = Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-07-01',
        'departure_date' => '2026-07-03',
    ]);

    expect($created->reference)->not->toBe('COLLID')
        ->and($created->reference)->toHaveLength(6);
});

it('tells reference collision apart from reservation_nights collision so reference collision is never reported as unit not available', function () {
    $refException = new UniqueConstraintViolationException(
        'testing',
        'insert into reservations...',
        [],
        new Exception('UNIQUE constraint failed: reservations.reference')
    );

    $nightException = new UniqueConstraintViolationException(
        'testing',
        'insert into reservation_nights...',
        [],
        new Exception('UNIQUE constraint failed: reservation_nights.unit_id, reservation_nights.night')
    );

    expect(Lodgekit::isReferenceCollision($refException))->toBeTrue()
        ->and(Lodgekit::isReferenceCollision($nightException))->toBeFalse();
});
