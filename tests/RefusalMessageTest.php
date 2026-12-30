<?php

use Illuminate\Support\Facades\Lang;
use Illuminate\Validation\ValidationException;
use Lodgekit\Exceptions\UnitNotAvailable;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Guest;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;

beforeEach(function () {
    createTestProperty();
});

/**
 * The refusals, by form field, of booking unit 201 of the "Single" room type.
 *
 * @return array<string, list<string>>
 */
function refusalsForParty(int $maxAdults, int $maxOccupancy, int $adults, int $children = 0): array
{
    $roomType = RoomType::factory()->create(['name' => 'Single', 'max_adults' => $maxAdults, 'max_occupancy' => $maxOccupancy]);

    try {
        Lodgekit::createReservation([
            'unit_id' => Unit::factory()->create(['name' => '201', 'room_type_id' => $roomType->id])->id,
            'guest_id' => Guest::factory()->create()->id,
            'arrival_date' => '2027-01-05',
            'departure_date' => '2027-01-07',
            'adults' => $adults,
            'children' => $children,
        ]);
    } catch (ValidationException $exception) {
        return $exception->errors();
    }

    return [];
}

it('names the unit, its room type and the limit of adults', function (string $locale, int $limit, string $expected) {
    app()->setLocale($locale);

    expect(refusalsForParty(maxAdults: $limit, maxOccupancy: $limit, adults: $limit + 1))
        ->toBe(['adults' => [$expected]]);
})->with([
    'en, 1' => ['en', 1, 'Unit 201 (Single) takes at most 1 adult.'],
    'en, 2' => ['en', 2, 'Unit 201 (Single) takes at most 2 adults.'],
    'uk, 1' => ['uk', 1, 'Юніт 201 (Single) вміщує щонайбільше 1 дорослого.'],
    'uk, 2' => ['uk', 2, 'Юніт 201 (Single) вміщує щонайбільше 2 дорослих.'],
    'uk, 5' => ['uk', 5, 'Юніт 201 (Single) вміщує щонайбільше 5 дорослих.'],
]);

it('names the unit, its room type and the limit of guests', function (string $locale, int $limit, string $expected) {
    app()->setLocale($locale);

    expect(refusalsForParty(maxAdults: 1, maxOccupancy: $limit, adults: 1, children: $limit))
        ->toBe(['children' => [$expected]]);
})->with([
    'en, 1' => ['en', 1, 'Unit 201 (Single) takes at most 1 guest.'],
    'en, 2' => ['en', 2, 'Unit 201 (Single) takes at most 2 guests.'],
    'uk, 1' => ['uk', 1, 'Юніт 201 (Single) вміщує щонайбільше 1 гостя.'],
    'uk, 2' => ['uk', 2, 'Юніт 201 (Single) вміщує щонайбільше 2 гостей.'],
    'uk, 5' => ['uk', 5, 'Юніт 201 (Single) вміщує щонайбільше 5 гостей.'],
]);

it('still words a limit with the text an app has published', function (string $key, string $published, int $adults, int $children, array $expected) {
    app()->setLocale('en');
    Lang::addLines(["reservation.{$key}" => $published], 'en', 'lodgekit');

    expect(refusalsForParty(maxAdults: 2, maxOccupancy: 3, adults: $adults, children: $children))
        ->toBe($expected);
})->with([
    'adults' => ['max_adults_exceeded', 'Adults cannot exceed maximum adults (:max).', 3, 0, ['adults' => ['Adults cannot exceed maximum adults (2).']]],
    'guests' => ['max_occupancy_exceeded', 'Total party size cannot exceed maximum occupancy (:max).', 2, 2, ['children' => ['Total party size cannot exceed maximum occupancy (3).']]],
]);

it('does not say that a guest has a unit whose nights are claimed without a reservation', function (string $locale, string $expected) {
    app()->setLocale($locale);

    expect(UnitNotAvailable::forNights(null, ['2027-01-05'])->errors())
        ->toBe(['unit_id' => [$expected]]);
})->with([
    'en' => ['en', 'The unit is not available for these nights (taken without a reservation on 5 Jan 2027).'],
    'uk' => ['uk', 'Юніт недоступний на ці ночі (зайнято без бронювання: 5 січ 2027).'],
]);

it('names the unit and its room type when its nights are taken', function (string $locale, string $expected) {
    $unit = Unit::factory()->create(['name' => '201', 'room_type_id' => RoomType::factory()->create(['name' => 'Single'])->id]);
    $book = fn () => Lodgekit::createReservation([
        'unit_id' => $unit->id,
        'guest_id' => Guest::factory()->create()->id,
        'arrival_date' => '2027-01-05',
        'departure_date' => '2027-01-07',
    ]);
    $reference = $book()->reference;
    app()->setLocale($locale);

    expect($book)->toThrow(UnitNotAvailable::class, sprintf($expected, $reference));
})->with([
    'en' => ['en', 'Unit 201 (Single) is not available for these nights (conflicts with reservation %s on 5 Jan 2027 – 6 Jan 2027).'],
    'uk' => ['uk', 'Юніт 201 (Single) недоступний на ці ночі (конфлікт із бронюванням %s на 5 січ 2027 – 6 січ 2027).'],
]);
