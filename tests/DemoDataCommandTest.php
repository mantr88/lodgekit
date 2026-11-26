<?php

use Carbon\CarbonImmutable;
use Lodgekit\Console\DemoDataCommand;
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Property;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationAction;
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

    artisan('lodgekit:demo')
        ->expectsOutputToContain(__('lodgekit::demo.refused'))
        ->assertFailed();

    expect(Reservation::query()->count())->toBe(1)
        ->and(Guest::query()->count())->toBe(1);
});

it('names the demo guests from its fixed list', function () {
    artisan('lodgekit:demo')->assertSuccessful();

    $names = array_column(DemoDataCommand::GUESTS, 0);

    expect(Guest::query()->pluck('name')->diff($names))->toBeEmpty()
        ->and(Guest::query()->pluck('email')->every(fn (string $email): bool => str_ends_with($email, '@example.com')))->toBeTrue()
        ->and(Guest::query()->pluck('phone')->every(fn (string $phone): bool => str_starts_with($phone, '+380')))->toBeTrue();
});

it('performs the actions at plausible moments in the property time zone', function () {
    artisan('lodgekit:demo')->assertSuccessful();

    $checkedOut = Reservation::query()->where('status', ReservationStatus::CheckedOut)->get();
    $inHouse = Reservation::query()->where('status', ReservationStatus::CheckedIn)->get();

    expect($checkedOut)->not->toBeEmpty()
        ->and($checkedOut->every(fn (Reservation $reservation): bool => $reservation->checkedOutAt()->toDateString() === $reservation->departure_date->toDateString()))->toBeTrue()
        ->and($checkedOut->every(fn (Reservation $reservation): bool => $reservation->checkedOutAt()->hour === 12))->toBeTrue()
        ->and($checkedOut->every(fn (Reservation $reservation): bool => $reservation->checkedInAt()->toDateString() === $reservation->arrival_date->toDateString()))->toBeTrue()
        ->and($checkedOut->every(fn (Reservation $reservation): bool => ! Lodgekit::reservationActions()->can($reservation, ReservationActionType::UndoCheckOut)))->toBeTrue()
        ->and($inHouse)->not->toBeEmpty()
        ->and($inHouse->every(fn (Reservation $reservation): bool => $reservation->checkedInAt()->toDateString() === $reservation->arrival_date->toDateString()))->toBeTrue()
        ->and($inHouse->every(fn (Reservation $reservation): bool => $reservation->checkedInAt()->hour === 14))->toBeTrue();
});

it('never records an action in the future', function () {
    artisan('lodgekit:demo')->assertSuccessful();

    expect(ReservationAction::query()->pluck('performed_at')->every(fn ($performedAt): bool => $performedAt->lte(now())))->toBeTrue();
});

it('runs over existing reservations when forced, reusing the property', function () {
    Lodgekit::createProperty([
        'name' => 'Hostel Dnipro',
        'timezone' => 'Europe/Kyiv',
        'currency' => 'UAH',
        'check_in_hour' => 14,
        'check_out_hour' => 12,
    ]);
    Reservation::factory()->create();

    artisan('lodgekit:demo --force')->assertSuccessful();

    expect(Property::query()->count())->toBe(1)
        ->and(Property::query()->firstOrFail()->name)->toBe('Hostel Dnipro')
        ->and(Reservation::query()->count())->toBeGreaterThan(10);
});

it('skips stays on a unit that cannot take them without leaving a guest behind', function () {
    createTestProperty();
    $unit = Unit::factory()->withdrawn()->create(['name' => '101']);

    artisan('lodgekit:demo')->assertSuccessful();

    expect(Reservation::query()->where('unit_id', $unit->id)->exists())->toBeFalse()
        ->and(Reservation::query()->count())->toBeGreaterThan(5)
        ->and(Guest::query()->doesntHave('reservations')->count())->toBe(0);
});

it('skips a stay that conflicts with an existing reservation and says why', function () {
    createTestProperty();
    $unit = Unit::factory()->create(['name' => '101']);
    $existing = Reservation::factory()->for($unit)->create(['arrival_date' => '2026-06-10', 'departure_date' => '2026-06-11']);

    artisan('lodgekit:demo --force')
        ->expectsOutputToContain($existing->reference)
        ->assertSuccessful();

    expect(Reservation::query()->where('unit_id', $unit->id)->whereKeyNot($existing->id)->whereDate('arrival_date', '2026-06-10')->exists())->toBeFalse()
        ->and(Reservation::query()->count())->toBeGreaterThan(5)
        ->and(Guest::query()->doesntHave('reservations')->count())->toBe(0);
});

it('takes today in the time zone of the property, not in UTC', function () {
    // 2026-06-10 01:30 in Kyiv is still 2026-06-09 in UTC
    $this->travelTo(CarbonImmutable::parse('2026-06-10 01:30:00', 'Europe/Kyiv'));

    artisan('lodgekit:demo')->assertSuccessful();

    expect(Reservation::query()->whereIn('status', [ReservationStatus::Pending, ReservationStatus::Confirmed])->whereDate('arrival_date', '2026-06-10')->exists())->toBeTrue()
        ->and(Reservation::query()->where('status', ReservationStatus::CheckedIn)->whereDate('departure_date', '2026-06-10')->exists())->toBeTrue()
        ->and(ReservationAction::query()->pluck('performed_at')->every(fn ($performedAt): bool => $performedAt->lte(now())))->toBeTrue();
});

it('uses the property that is already set up', function () {
    createTestProperty();

    artisan('lodgekit:demo')->assertSuccessful();

    expect(Property::query()->count())->toBe(1);
});
