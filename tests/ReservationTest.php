<?php

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;
use Lodgekit\Tests\Support\CustomReservation;
use Lodgekit\Tests\Support\CustomReservationNight;
use Lodgekit\Tests\Support\TestUser;

beforeEach(function () {
    Lodgekit::createProperty([
        'name' => 'Villa Rosa',
        'timezone' => 'Europe/Kyiv',
        'currency' => 'UAH',
        'check_in_hour' => 14,
        'check_out_hour' => 12,
    ]);
});

it('stores unit, guest, arrival, departure, party size, nightly rate, status, reference, and created_by', function () {
    $roomType = RoomType::factory()->create([
        'max_adults' => 2,
        'max_occupancy' => 3,
        'base_price' => 120000,
    ]);
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $guest = Guest::factory()->create();
    $staff = TestUser::create([
        'name' => 'John Staff',
        'email' => 'staff@example.com',
        'password' => 'secret',
    ]);

    $reservation = Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-06-01',
        'departure_date' => '2026-06-04',
        'adults' => 2,
        'children' => 1,
    ], createdBy: $staff);

    expect($reservation->fresh())
        ->unit_id->toBe($unit->id)
        ->guest_id->toBe($guest->id)
        ->arrival_date->toDateString()->toBe('2026-06-01')
        ->departure_date->toDateString()->toBe('2026-06-04')
        ->departure_date_before_checkout->toBeNull()
        ->adults->toBe(2)
        ->children->toBe(1)
        ->nightly_rate->toBe(120000)
        ->status->toBe(ReservationStatus::Confirmed)
        ->reference->toHaveLength(6)
        ->created_by_id->toBe($staff->id)
        ->created_by_type->toBe($staff->getMorphClass())
        ->and($reservation->createdBy->is($staff))->toBeTrue()
        ->and($reservation->unit->is($unit))->toBeTrue()
        ->and($reservation->guest->is($guest))->toBeTrue()
        ->and($reservation->roomType->is($roomType))->toBeTrue();
});

it('refuses deleting a unit that a reservation refers to at database level', function () {
    $reservation = Reservation::factory()->create();

    expect(fn () => $reservation->unit->delete())->toThrow(QueryException::class);
});

it('refuses deleting a room type that a reservation refers to at database level', function () {
    $reservation = Reservation::factory()->create();

    expect(fn () => $reservation->unit->roomType->delete())->toThrow(QueryException::class);
});

it('refuses deleting a guest that a reservation refers to at database level', function () {
    $reservation = Reservation::factory()->create();

    expect(fn () => $reservation->guest->delete())->toThrow(QueryException::class);
});

it('computes reservation total as nightly rate times nights and never stores it', function () {
    expect(Schema::hasColumn('reservations', 'total'))->toBeFalse();

    $reservation = Reservation::factory()->create([
        'arrival_date' => '2026-07-10',
        'departure_date' => '2026-07-13', // 3 nights
        'nightly_rate' => 150000,
    ]);

    expect($reservation->nights)->toBe(3)
        ->and($reservation->total)->toBe(450000);
});

it('starts nightly rate as the room types base price and leaves it unchanged when base price changes later', function () {
    $roomType = RoomType::factory()->create(['base_price' => 80000]);
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $guest = Guest::factory()->create();

    $reservation = Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-08-01',
        'departure_date' => '2026-08-03',
    ]);

    expect($reservation->nightly_rate)->toBe(80000);

    // Update room type base price
    $roomType->update(['base_price' => 110000]);

    expect($reservation->fresh()->nightly_rate)->toBe(80000);
});

it('allows nightly rate to be zero for a free stay', function () {
    $roomType = RoomType::factory()->create(['base_price' => 100000]);
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $guest = Guest::factory()->create();

    $reservation = Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-08-05',
        'departure_date' => '2026-08-07',
        'nightly_rate' => 0,
    ]);

    expect($reservation->nightly_rate)->toBe(0)
        ->and($reservation->total)->toBe(0);
});

it('refuses negative nightly rate', function () {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-08-05',
        'departure_date' => '2026-08-07',
        'nightly_rate' => -500,
    ]);
})->throws(ValidationException::class);

it('refuses a nightly rate that is not a whole number of minor units instead of truncating it', function (mixed $rate) {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    try {
        Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'guest_id' => $guest->id,
            'arrival_date' => '2026-08-05',
            'departure_date' => '2026-08-07',
            'nightly_rate' => $rate,
        ]);
    } catch (ValidationException $exception) {
        expect($exception->errors())->toHaveKey('nightly_rate')
            ->and(Reservation::query()->count())->toBe(0);

        return;
    }

    $this->fail('The nightly rate was accepted.');
})->with(['decimal string' => '1234.56', 'float' => 1234.56, 'text' => 'abc', 'empty string' => '']);

it('refuses a fractional nightly rate on update and keeps the stored one', function () {
    $reservation = Reservation::factory()->create(['nightly_rate' => 15000]);

    expect(fn () => Lodgekit::updateReservation($reservation, ['nightly_rate' => '1234.56']))
        ->toThrow(ValidationException::class);

    expect($reservation->fresh()->nightly_rate)->toBe(15000);
});

it('accepts a nightly rate given as an integer string or a whole float', function (mixed $rate) {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    $reservation = Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-08-05',
        'departure_date' => '2026-08-07',
        'nightly_rate' => $rate,
    ]);

    expect($reservation->nightly_rate)->toBe(15000);
})->with(['string' => '15000', 'float' => 15000.0]);

it('assigns reference at creation and refuses changing it', function () {
    $reservation = Reservation::factory()->create();
    $originalReference = $reservation->reference;

    expect(strlen($originalReference))->toBe(6);

    expect(function () use ($reservation) {
        $reservation->update(['reference' => 'NEWREF']);
    })->toThrow(LogicException::class, 'cannot be changed');

    expect($reservation->fresh()->reference)->toBe($originalReference);
});

it('looks up reservation by normalised reference', function () {
    $reservation = Reservation::factory()->create(['reference' => 'BCDFGH']);

    expect(Lodgekit::findReservation('bcdfgh')?->is($reservation))->toBeTrue()
        ->and(Lodgekit::findReservation('bcdf-gh')?->is($reservation))->toBeTrue()
        ->and(Lodgekit::findReservation('  BC-DF  GH ')?->is($reservation))->toBeTrue()
        ->and(Reservation::findByReference('bcdfgh')?->is($reservation))->toBeTrue()
        ->and(Lodgekit::findReservation('UNKNOWN'))->toBeNull();
});

it('creates the replacement models through the domain entry point when configured', function () {
    config()->set('lodgekit.models.reservation', CustomReservation::class);
    config()->set('lodgekit.models.reservation_night', CustomReservationNight::class);

    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    $reservation = Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-09-01',
        'departure_date' => '2026-09-03',
    ]);

    expect($reservation)->toBeInstanceOf(CustomReservation::class);

    $night = CustomReservationNight::query()->where('reservation_id', $reservation->id)->first();
    expect($night)->toBeInstanceOf(CustomReservationNight::class);
});

it('allows property currency to change while no reservation exists, and refuses change once any reservation exists', function () {
    expect(Lodgekit::property()->isCurrencyLocked())->toBeFalse();

    // Change currency while no reservation exists -> succeeds
    Lodgekit::updateProperty(['currency' => 'EUR']);
    expect(Lodgekit::property()->currency)->toBe('EUR');

    // Create a reservation (Confirmed)
    $reservation = Reservation::factory()->create();
    expect(Lodgekit::property()->isCurrencyLocked())->toBeTrue();

    // Now changing currency is refused
    expect(fn () => Lodgekit::updateProperty(['currency' => 'USD']))
        ->toThrow(ValidationException::class);
});

it('refuses property currency change when only a Cancelled reservation exists', function () {
    ReservationNight::query()->delete();
    Reservation::query()->delete();

    expect(Lodgekit::property()->isCurrencyLocked())->toBeFalse();

    $cancelled = Reservation::factory()->status(ReservationStatus::Cancelled)->create();

    expect(ReservationNight::where('reservation_id', $cancelled->id)->count())->toBe(0)
        ->and(Lodgekit::property()->isCurrencyLocked())->toBeTrue();

    expect(fn () => Lodgekit::updateProperty(['currency' => 'USD']))
        ->toThrow(ValidationException::class);
});
