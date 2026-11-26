<?php

use Carbon\CarbonImmutable;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Property;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;

use function Pest\Laravel\artisan;

beforeEach(function () {
    // 2026-06-10 in the Europe/Kyiv time zone of the demo property
    $this->travelTo(CarbonImmutable::parse('2026-06-10 09:00:00', 'Europe/Kyiv'));
});

it('fills an empty install with a property, room types, units, guests and reservations', function () {
    artisan('lodgekit:demo')->assertSuccessful();

    expect(Property::query()->count())->toBe(1)
        ->and(RoomType::query()->count())->toBeGreaterThan(1)
        ->and(Unit::query()->count())->toBeGreaterThan(RoomType::query()->count())
        ->and(Guest::query()->count())->toBeGreaterThan(5)
        ->and(Reservation::query()->count())->toBeGreaterThan(10);
});

it('creates reservations around today for every daily-operation view', function () {
    artisan('lodgekit:demo')->assertSuccessful();

    $today = Lodgekit::property()->today()->toDateString();
    $open = [ReservationStatus::Pending, ReservationStatus::Confirmed];

    $arrivals = Reservation::query()->whereIn('status', $open)->whereDate('arrival_date', '<=', $today)->get();
    $inHouse = Reservation::query()->where('status', ReservationStatus::CheckedIn)->get();
    $departures = $inHouse->filter(fn (Reservation $reservation): bool => $reservation->departure_date->toDateString() <= $today);

    expect($arrivals->filter(fn (Reservation $reservation): bool => $reservation->arrival_date->toDateString() === $today))->not->toBeEmpty()
        ->and($arrivals->filter(fn (Reservation $reservation): bool => $reservation->arrival_date->toDateString() < $today))->not->toBeEmpty()
        ->and($inHouse)->not->toBeEmpty()
        ->and($departures->filter(fn (Reservation $reservation): bool => $reservation->departure_date->toDateString() === $today))->not->toBeEmpty()
        ->and($departures->filter(fn (Reservation $reservation): bool => $reservation->departure_date->toDateString() < $today))->not->toBeEmpty()
        ->and(Reservation::query()->where('status', ReservationStatus::Cancelled)->exists())->toBeTrue()
        ->and(Reservation::query()->where('status', ReservationStatus::CheckedOut)->exists())->toBeTrue();
});

it('never double-books a unit', function () {
    artisan('lodgekit:demo')->assertSuccessful();

    $occupying = Reservation::query()->get()->filter(fn (Reservation $reservation): bool => $reservation->status->occupiesNights());

    expect(ReservationNight::query()->count())->toBe($occupying->sum(fn (Reservation $reservation): int => $reservation->nights))
        ->and(Reservation::query()->get()->every(fn (Reservation $reservation): bool => $reservation->adults <= $reservation->unit->roomType->max_adults))->toBeTrue();
});

it('records the demo actions without naming a staff member', function () {
    artisan('lodgekit:demo')->assertSuccessful();

    $checkedIn = Reservation::query()->where('status', ReservationStatus::CheckedIn)->firstOrFail();

    expect($checkedIn->actions)->not->toBeEmpty()
        ->and($checkedIn->actions->every(fn ($action): bool => $action->staff_type === null))->toBeTrue();
});

it('refuses to run when reservations already exist', function () {
    createTestProperty();
    Reservation::factory()->create();

    artisan('lodgekit:demo')->assertFailed();

    expect(Reservation::query()->count())->toBe(1)
        ->and(Guest::query()->count())->toBe(1);
});

it('runs over existing reservations when forced, reusing the property', function () {
    $property = createTestProperty();
    Reservation::factory()->create();

    artisan('lodgekit:demo --force')->assertSuccessful();

    expect(Property::query()->count())->toBe(1)
        ->and(Property::query()->firstOrFail()->name)->toBe($property->name)
        ->and(Reservation::query()->count())->toBeGreaterThan(10);
});

it('uses the property that is already set up', function () {
    createTestProperty();

    artisan('lodgekit:demo')->assertSuccessful();

    expect(Property::query()->count())->toBe(1);
});
