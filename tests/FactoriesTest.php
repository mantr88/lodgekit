<?php

use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Support\Facades\Validator;
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Property;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationAction;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;

it('makes a valid property', function () {
    $property = Property::factory()->create();

    expect(Validator::make($property->only(array_keys(Property::validationRules())), Property::validationRules())->passes())->toBeTrue()
        ->and($property->id)->toBe(Property::SINGLETON_ID);
});

it('makes a valid room type', function () {
    $roomType = RoomType::factory()->create();

    expect(Validator::make($roomType->only(array_keys(RoomType::validationRules())), RoomType::validationRules())->passes())->toBeTrue();
});

it('makes units with distinct names that belong to a room type', function () {
    $units = Unit::factory()->count(5)->create();

    expect($units->pluck('name')->unique())->toHaveCount(5)
        ->and($units->every(fn (Unit $unit): bool => $unit->roomType instanceof RoomType))->toBeTrue()
        ->and($units->every(fn (Unit $unit): bool => ! $unit->isWithdrawn()))->toBeTrue();
});

it('makes a valid guest', function () {
    $guest = Guest::factory()->create();

    expect(Validator::make($guest->only(array_keys(Guest::validationRules())), Guest::validationRules())->passes())->toBeTrue()
        ->and($guest->isAnonymised())->toBeFalse();
});

it('makes valid reservations, each on its own unit', function () {
    createTestProperty();

    $reservations = Reservation::factory()->count(6)->create();

    expect($reservations->pluck('reference')->unique())->toHaveCount(6)
        ->and($reservations->pluck('unit_id')->unique())->toHaveCount(6)
        ->and($reservations->every(fn (Reservation $reservation): bool => $reservation->departure_date->gt($reservation->arrival_date)))->toBeTrue()
        ->and($reservations->every(fn (Reservation $reservation): bool => $reservation->adults <= $reservation->unit->roomType->max_adults))->toBeTrue()
        ->and(ReservationNight::query()->count())->toBe($reservations->sum(fn (Reservation $reservation): int => $reservation->nights))
        ->and(ReservationNight::query()->selectRaw('unit_id, night')->groupBy('unit_id', 'night')->havingRaw('count(*) > 1')->count())->toBe(0);
});

it('makes reservations that share a unit without overlapping when their dates are given', function () {
    createTestProperty();
    $unit = Unit::factory()->create();

    $reservations = Reservation::factory()
        ->count(3)
        ->for($unit)
        ->state(new Sequence(
            ['arrival_date' => '2030-01-01', 'departure_date' => '2030-01-03'],
            ['arrival_date' => '2030-01-03', 'departure_date' => '2030-01-04'],
            ['arrival_date' => '2030-01-10', 'departure_date' => '2030-01-12'],
        ))
        ->create();

    expect($reservations->pluck('unit_id')->unique()->all())->toBe([$unit->id])
        ->and(ReservationNight::query()->where('unit_id', $unit->id)->count())->toBe(5)
        ->and(ReservationNight::query()->selectRaw('unit_id, night')->groupBy('unit_id', 'night')->havingRaw('count(*) > 1')->count())->toBe(0);
});

it('does not occupy nights for a cancelled reservation', function () {
    createTestProperty();

    Reservation::factory()->status(ReservationStatus::Cancelled)->create();

    expect(ReservationNight::query()->count())->toBe(0);
});

it('makes a night row that is the single night of a reservation', function () {
    createTestProperty();

    $night = ReservationNight::factory()->create();

    expect($night->reservation)->toBeInstanceOf(Reservation::class)
        ->and($night->reservation->status->occupiesNights())->toBeTrue()
        ->and($night->unit_id)->toBe($night->reservation->unit_id)
        ->and($night->night->toDateString())->toBe($night->reservation->arrival_date->toDateString())
        ->and($night->reservation->occupiedNights)->toHaveCount(1)
        ->and($night->reservation->occupiedNights->first()->is($night))->toBeTrue();
});

it('makes a recorded reservation action', function () {
    createTestProperty();

    $action = ReservationAction::factory()->create();

    expect($action->reservation)->toBeInstanceOf(Reservation::class)
        ->and($action->action)->toBe(ReservationActionType::Confirm)
        ->and($action->from_status)->toBe(ReservationStatus::Pending)
        ->and($action->to_status)->toBe(ReservationStatus::Confirmed)
        ->and($action->staff_type)->toBeNull();
});

it('records an action on a reservation that is in the resulting status', function () {
    createTestProperty();

    $action = ReservationAction::factory()->action(ReservationActionType::CheckOut)->create();

    expect($action->to_status)->toBe(ReservationStatus::CheckedOut)
        ->and($action->reservation->status)->toBe(ReservationStatus::CheckedOut);
});
