<?php

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Lodgekit\ModelMap;
use Lodgekit\Models\RoomType;

it('stores name, max adults, max occupancy and base price in minor units', function () {
    /** @var RoomType $roomType */
    $roomType = RoomType::query()->create([
        'name' => 'Double Room',
        'max_adults' => 2,
        'max_occupancy' => 3,
        'base_price' => 150000,
    ]);

    expect($roomType->name)->toBe('Double Room')
        ->and($roomType->max_adults)->toBe(2)
        ->and($roomType->max_occupancy)->toBe(3)
        ->and($roomType->base_price)->toBe(150000)
        ->and($roomType->id)->not->toBeNull();
});

it('validates that max adults must be at least 1', function (int $adults) {
    $rules = RoomType::validationRules();

    expect(fn () => Validator::make([
        'name' => 'Double Room',
        'max_adults' => $adults,
        'max_occupancy' => 2,
        'base_price' => 10000,
    ], $rules)->validate())->toThrow(ValidationException::class);
})->with([0, -1, -5]);

it('validates that max occupancy must be at least max adults', function () {
    $rules = RoomType::validationRules();

    expect(fn () => Validator::make([
        'name' => 'Family Suite',
        'max_adults' => 3,
        'max_occupancy' => 2,
        'base_price' => 20000,
    ], $rules)->validate())->toThrow(ValidationException::class);
});

it('validates that base price cannot be negative', function () {
    $rules = RoomType::validationRules();

    expect(fn () => Validator::make([
        'name' => 'Single Room',
        'max_adults' => 1,
        'max_occupancy' => 1,
        'base_price' => -100,
    ], $rules)->validate())->toThrow(ValidationException::class);
});

it('allows base price to be zero for a free stay', function () {
    $rules = RoomType::validationRules();

    $validated = Validator::make([
        'name' => 'Complimentary Room',
        'max_adults' => 1,
        'max_occupancy' => 1,
        'base_price' => 0,
    ], $rules)->validate();

    expect($validated['base_price'])->toBe(0);
});

it('creates a room type through its factory', function () {
    $roomType = RoomType::factory()->create();

    expect($roomType)->toBeInstanceOf(RoomType::class)
        ->and($roomType->id)->not->toBeNull()
        ->and($roomType->name)->toBeString()
        ->and($roomType->max_adults)->toBeGreaterThanOrEqual(1)
        ->and($roomType->max_occupancy)->toBeGreaterThanOrEqual($roomType->max_adults)
        ->and($roomType->base_price)->toBeGreaterThanOrEqual(0);
});

it('creates the factory through the replacement class if one is configured', function () {
    $roomType = ModelMap::resolve('room_type')::factory()->create();

    expect($roomType)->toBeInstanceOf(RoomType::class);
});
