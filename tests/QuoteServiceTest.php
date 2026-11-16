<?php

use Lodgekit\Exceptions\PropertyNotConfigured;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Property;
use Lodgekit\Models\RoomType;
use Lodgekit\QuoteService;
use Lodgekit\Support\Money;
use Lodgekit\Tests\Support\CustomRoomType;

beforeEach(function () {
    Lodgekit::createProperty([
        'name' => 'Villa Rosa',
        'timezone' => 'Europe/Kyiv',
        'currency' => 'UAH',
        'check_in_hour' => 14,
        'check_out_hour' => 12,
    ]);
});

it('returns base price times nights for a room type and dates in the property currency', function () {
    $roomType = RoomType::factory()->create(['base_price' => 150000]); // 1500.00 UAH
    $service = new QuoteService;

    // June 1 to June 4 = 3 nights
    $quote = $service->quote($roomType, '2026-06-01', '2026-06-04');

    expect($quote)->toBeInstanceOf(Money::class)
        ->and($quote->minorUnits)->toBe(450000)
        ->and($quote->currency)->toBe('UAH')
        ->and($quote->display())->toBe('4500.00');
});

it('covers one-night stays in quotes', function () {
    $roomType = RoomType::factory()->create(['base_price' => 85000]);
    $service = new QuoteService;

    // 1-night stay
    $quote = $service->quote($roomType, '2026-06-01', '2026-06-02');

    expect($quote->minorUnits)->toBe(85000)
        ->and($quote->currency)->toBe('UAH')
        ->and($quote->display())->toBe('850.00');
});

it('quotes zero for a free stay with zero base price', function () {
    $roomType = RoomType::factory()->create(['base_price' => 0]);
    $service = new QuoteService;

    $quote = $service->quote($roomType, '2026-06-01', '2026-06-05');

    expect($quote->minorUnits)->toBe(0)
        ->and($quote->currency)->toBe('UAH')
        ->and($quote->display())->toBe('0.00');
});

it('quotes in the property currency with proper decimal places', function (string $currency, int $basePrice, int $expectedMinor, string $expectedDisplay) {
    Property::query()->delete();
    Lodgekit::createProperty([
        'name' => 'International Villa',
        'timezone' => 'UTC',
        'currency' => $currency,
        'check_in_hour' => 14,
        'check_out_hour' => 12,
    ]);

    $roomType = RoomType::factory()->create(['base_price' => $basePrice]);
    $service = new QuoteService;

    $quote = $service->quote($roomType, '2026-07-01', '2026-07-03'); // 2 nights

    expect($quote->minorUnits)->toBe($expectedMinor)
        ->and($quote->currency)->toBe($currency)
        ->and($quote->display())->toBe($expectedDisplay);
})->with([
    'JPY with 0 decimals' => ['JPY', 5000, 10000, '10000'],
    'KWD with 3 decimals' => ['KWD', 12500, 25000, '25.000'],
    'USD with 2 decimals' => ['USD', 10000, 20000, '200.00'],
]);

it('rejects departure date not after arrival date', function (string $arrival, string $departure) {
    $roomType = RoomType::factory()->create(['base_price' => 100000]);
    $service = new QuoteService;

    expect(fn () => $service->quote($roomType, $arrival, $departure))
        ->toThrow(InvalidArgumentException::class, 'Departure date must be after arrival date.');
})->with([
    'same date' => ['2026-06-01', '2026-06-01'],
    'departure before arrival' => ['2026-06-05', '2026-06-02'],
]);

it('accepts room type model or integer id', function () {
    $roomType = RoomType::factory()->create(['base_price' => 100000]);
    $service = new QuoteService;

    // By RoomType model
    expect($service->quote($roomType, '2026-06-01', '2026-06-03')->minorUnits)->toBe(200000);

    // By RoomType ID
    expect($service->quote($roomType->id, '2026-06-01', '2026-06-03')->minorUnits)->toBe(200000);
});

it('works with native DateTime and DateTimeImmutable instances', function () {
    $roomType = RoomType::factory()->create(['base_price' => 100000]);
    $service = new QuoteService;

    $arrival = new DateTimeImmutable('2026-06-01');
    $departure = new DateTimeImmutable('2026-06-04');

    $quote = $service->quote($roomType, $arrival, $departure);

    expect($quote->minorUnits)->toBe(300000);

    $arrivalDt = new DateTime('2026-06-01');
    $departureDt = new DateTime('2026-06-03');

    $quoteDt = $service->quote($roomType, $arrivalDt, $departureDt);

    expect($quoteDt->minorUnits)->toBe(200000);
});

it('throws PropertyNotConfigured when property is not set up', function () {
    Property::query()->delete();

    $service = new QuoteService;

    expect(fn () => $service->quote(1, '2026-06-01', '2026-06-03'))
        ->toThrow(PropertyNotConfigured::class);
});

it('resolves room type through ModelMap replacement in quotes', function () {
    config()->set('lodgekit.models.room_type', CustomRoomType::class);

    $roomType = CustomRoomType::create([
        'name' => 'Deluxe Suite',
        'max_adults' => 2,
        'max_occupancy' => 2,
        'base_price' => 200000,
    ]);

    $service = new QuoteService;
    $quote = $service->quote($roomType->id, '2026-06-01', '2026-06-03');

    expect($quote->minorUnits)->toBe(400000);
});
