<?php

use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Exceptions\PropertyNotConfigured;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Property;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;
use Lodgekit\Services\AvailabilityService;
use Lodgekit\Tests\Support\CustomUnit;

beforeEach(function () {
    Lodgekit::createProperty([
        'name' => 'Villa Rosa',
        'timezone' => 'Europe/Kyiv',
        'currency' => 'UAH',
        'check_in_hour' => 14,
        'check_out_hour' => 12,
    ]);
});

it('answers whether a unit is free when there are no reservations', function () {
    $unit = Unit::factory()->create();
    $service = new AvailabilityService;

    expect($service->isUnitFree($unit, '2026-06-01', '2026-06-05'))->toBeTrue();
});

it('reports a unit is not free when an occupying reservation exists', function (ReservationStatus $status) {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    $reservation = Reservation::factory()->create([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-15',
        'status' => $status,
    ]);

    // Populate night rows if occupying status
    if ($status->occupiesNights()) {
        $dates = ['2026-06-10', '2026-06-11', '2026-06-12', '2026-06-13', '2026-06-14'];
        foreach ($dates as $date) {
            ReservationNight::create([
                'reservation_id' => $reservation->id,
                'unit_id' => $unit->id,
                'night' => $date,
            ]);
        }
    }

    $service = new AvailabilityService;

    // Overlapping dates
    expect($service->isUnitFree($unit, '2026-06-12', '2026-06-14'))->toBeFalse()
        ->and($service->isUnitFree($unit, '2026-06-08', '2026-06-11'))->toBeFalse()
        ->and($service->isUnitFree($unit, '2026-06-14', '2026-06-18'))->toBeFalse();
})->with([
    [ReservationStatus::Pending],
    [ReservationStatus::Confirmed],
    [ReservationStatus::CheckedIn],
    [ReservationStatus::CheckedOut],
]);

it('covers back-to-back stays without collision', function () {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-15', // nights: 10, 11, 12, 13, 14
    ]);

    $service = new AvailabilityService;

    // A stay checking in on departure date of previous stay is free (back-to-back)
    expect($service->isUnitFree($unit, '2026-06-15', '2026-06-20'))->toBeTrue();

    // A stay checking out on arrival date of existing stay is free (back-to-back)
    expect($service->isUnitFree($unit, '2026-06-05', '2026-06-10'))->toBeTrue();

    // A stay overlapping even by 1 night is not free
    expect($service->isUnitFree($unit, '2026-06-14', '2026-06-16'))->toBeFalse();
});

it('covers one-night stays', function () {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-11', // only night 2026-06-10
    ]);

    $service = new AvailabilityService;

    // The single night itself is not free
    expect($service->isUnitFree($unit, '2026-06-10', '2026-06-11'))->toBeFalse();

    // The night before is free (back-to-back 1-night stay)
    expect($service->isUnitFree($unit, '2026-06-09', '2026-06-10'))->toBeTrue();

    // The night after is free (back-to-back 1-night stay)
    expect($service->isUnitFree($unit, '2026-06-11', '2026-06-12'))->toBeTrue();
});

it('ignores Cancelled and No-show reservations for availability', function (ReservationStatus $status) {
    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    Reservation::factory()->create([
        'unit_id' => $unit->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-15',
        'status' => $status,
    ]);

    $service = new AvailabilityService;

    // Cancelled / NoShow reservations occupy no nights, so unit is free
    expect($service->isUnitFree($unit, '2026-06-10', '2026-06-15'))->toBeTrue();
})->with([
    [ReservationStatus::Cancelled],
    [ReservationStatus::NoShow],
]);

it('never offers withdrawn units', function () {
    $roomType = RoomType::factory()->create(['max_adults' => 2, 'max_occupancy' => 2]);
    $withdrawnUnit = Unit::factory()->create(['room_type_id' => $roomType->id, 'is_withdrawn' => true]);
    $activeUnit = Unit::factory()->create(['room_type_id' => $roomType->id, 'is_withdrawn' => false]);

    $service = new AvailabilityService;

    // isUnitFree returns false for withdrawn unit even with no reservations
    expect($service->isUnitFree($withdrawnUnit, '2026-06-10', '2026-06-15'))->toBeFalse();
    expect($service->isUnitFree($activeUnit, '2026-06-10', '2026-06-15'))->toBeTrue();

    // freeUnits never returns withdrawn unit
    $freeUnits = $service->freeUnits($roomType, '2026-06-10', '2026-06-15', adultsOrPartySize: 2);
    expect($freeUnits->pluck('id')->all())->toBe([$activeUnit->id]);

    // When withdrawn unit returns to sale, it becomes available
    $withdrawnUnit->returnToSale();
    expect($service->isUnitFree($withdrawnUnit, '2026-06-10', '2026-06-15'))->toBeTrue();

    $freeUnitsAfter = $service->freeUnits($roomType, '2026-06-10', '2026-06-15', adultsOrPartySize: 2);
    expect($freeUnitsAfter->pluck('id')->all())->toContain($withdrawnUnit->id, $activeUnit->id);
});

it('finds free units of a room type that fit party size for given dates', function () {
    $roomType = RoomType::factory()->create(['max_adults' => 2, 'max_occupancy' => 3]);
    $unit1 = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $unit2 = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $guest = Guest::factory()->create();

    // Book unit 1 for June 10-15
    Lodgekit::createReservation([
        'unit_id' => $unit1->id,
        'guest_id' => $guest->id,
        'arrival_date' => '2026-06-10',
        'departure_date' => '2026-06-15',
    ]);

    $service = new AvailabilityService;

    // During June 10-15, only unit 2 is free
    $free = $service->freeUnits($roomType, '2026-06-10', '2026-06-15', adultsOrPartySize: 2, children: 1);
    expect($free->pluck('id')->all())->toBe([$unit2->id]);

    // Party size exceeding max_adults (3 > 2) is not offered any units
    $exceedsAdults = $service->freeUnits($roomType, '2026-06-10', '2026-06-15', adultsOrPartySize: 3, children: 0);
    expect($exceedsAdults)->toBeEmpty();

    // Party size exceeding max_occupancy (2 adults + 2 children = 4 > 3) is not offered any units
    $exceedsOccupancy = $service->freeUnits($roomType, '2026-06-10', '2026-06-15', adultsOrPartySize: 2, children: 2);
    expect($exceedsOccupancy)->toBeEmpty();

    // Both units are free after June 15
    $after = $service->freeUnits($roomType, '2026-06-15', '2026-06-20', adultsOrPartySize: 1);
    expect($after->pluck('id')->all())->toContain($unit1->id, $unit2->id);
});

it('supports party size as array and integer ID for unit or room type', function () {
    $roomType = RoomType::factory()->create(['max_adults' => 2, 'max_occupancy' => 3]);
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);

    $service = new AvailabilityService;

    expect($service->isUnitFree($unit->id, '2026-06-01', '2026-06-05'))->toBeTrue();

    $free = $service->freeUnits($roomType->id, '2026-06-01', '2026-06-05', ['adults' => 2, 'children' => 1]);
    expect($free->pluck('id')->all())->toBe([$unit->id]);
});

it('throws PropertyNotConfigured when property is not set up', function () {
    Property::query()->delete();

    $service = new AvailabilityService;

    expect(fn () => $service->isUnitFree(1, '2026-06-01', '2026-06-05'))
        ->toThrow(PropertyNotConfigured::class);
});

it('resolves unit through ModelMap replacement', function () {

    config()->set('lodgekit.models.unit', CustomUnit::class);

    $roomType = RoomType::factory()->create(['max_adults' => 2, 'max_occupancy' => 2]);
    $unit = CustomUnit::create([
        'name' => '101',
        'room_type_id' => $roomType->id,
        'is_withdrawn' => false,
    ]);

    $service = new AvailabilityService;
    $free = $service->freeUnits($roomType, '2026-06-01', '2026-06-05');

    expect($free->first())->toBeInstanceOf(CustomUnit::class);
});
