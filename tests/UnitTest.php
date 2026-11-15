<?php

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Lodgekit\ModelMap;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;
use Lodgekit\Tests\Support\CustomUnit;

it('stores a name and a room type and starts on sale', function () {
    $roomType = RoomType::factory()->create();

    $unit = Unit::create([
        'name' => '101',
        'room_type_id' => $roomType->id,
    ]);

    expect($unit->fresh())
        ->name->toBe('101')
        ->room_type_id->toBe($roomType->id)
        ->is_withdrawn->toBeFalse()
        ->isWithdrawn()->toBeFalse();
});

it('has reservations and reservationNights relations', function () {
    $unit = Unit::factory()->create();
    expect($unit->reservations())->toBeInstanceOf(HasMany::class)
        ->and($unit->reservationNights())->toBeInstanceOf(HasMany::class);
});

it('belongs to a room type', function () {
    $roomType = RoomType::factory()->create(['name' => 'Superior Double']);
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);

    expect($unit->roomType)->toBeInstanceOf(RoomType::class)
        ->and($unit->roomType->id)->toBe($roomType->id)
        ->and($unit->roomType->name)->toBe('Superior Double');
});

it('allows room type to access its units', function () {
    $roomType = RoomType::factory()->create();
    $unit1 = Unit::factory()->create(['name' => '101', 'room_type_id' => $roomType->id]);
    $unit2 = Unit::factory()->create(['name' => '102', 'room_type_id' => $roomType->id]);

    expect($roomType->units)->toHaveCount(2)
        ->and($roomType->units->pluck('name')->all())->toEqualCanonicalizing(['101', '102']);
});

it('enforces unique unit name at database level', function () {
    $roomType = RoomType::factory()->create();

    Unit::create(['name' => '101', 'room_type_id' => $roomType->id]);
    Unit::create(['name' => '101', 'room_type_id' => $roomType->id]);
})->throws(QueryException::class);

it('requires name and room type at database level', function (array $attributes) {
    Unit::create($attributes);
})->with([
    [['name' => null, 'room_type_id' => 1]],
    [['name' => '101', 'room_type_id' => null]],
])->throws(QueryException::class);

it('withdraws and returns a unit to sale', function () {
    $unit = Unit::factory()->create();

    expect($unit->isWithdrawn())->toBeFalse();

    $unit->withdraw();

    expect($unit->fresh()->isWithdrawn())->toBeTrue()
        ->and($unit->fresh()->is_withdrawn)->toBeTrue();

    $unit->returnToSale();

    expect($unit->fresh()->isWithdrawn())->toBeFalse()
        ->and($unit->fresh()->is_withdrawn)->toBeFalse();
});

it('has a factory that creates valid units', function () {
    $unit = Unit::factory()->create();

    expect($unit)->toBeInstanceOf(Unit::class)
        ->and($unit->id)->not->toBeNull()
        ->and($unit->name)->toBeString()->not->toBeEmpty()
        ->and($unit->roomType)->toBeInstanceOf(RoomType::class)
        ->and($unit->isWithdrawn())->toBeFalse();
});

it('has a factory state for withdrawn units', function () {
    $unit = Unit::factory()->withdrawn()->create();

    expect($unit->isWithdrawn())->toBeTrue()
        ->and($unit->is_withdrawn)->toBeTrue();
});

it('creates the replacement model through the factory when configured in model map', function () {
    config()->set('lodgekit.models.unit', CustomUnit::class);

    $unit = Unit::factory()->create();

    expect($unit)->toBeInstanceOf(CustomUnit::class)
        ->and(ModelMap::resolve('unit'))->toBe(CustomUnit::class);
});

it('fails validation when unit name is duplicated', function () {
    $roomType = RoomType::factory()->create();
    Unit::factory()->create(['name' => '101', 'room_type_id' => $roomType->id]);

    $rules = Unit::validationRules();

    expect(fn () => Validator::make([
        'name' => '101',
        'room_type_id' => $roomType->id,
    ], $rules)->validate())->toThrow(ValidationException::class);
});

it('passes validation when ignoreId matches existing unit id', function () {
    $roomType = RoomType::factory()->create();
    $existing = Unit::factory()->create(['name' => '101', 'room_type_id' => $roomType->id]);

    $rules = Unit::validationRules($existing->id);

    $validated = Validator::make([
        'name' => '101',
        'room_type_id' => $roomType->id,
    ], $rules)->validate();

    expect($validated['name'])->toBe('101')
        ->and($validated['room_type_id'])->toBe($roomType->id);
});

it('fails validation when room type does not exist', function () {
    $rules = Unit::validationRules();

    expect(fn () => Validator::make([
        'name' => '102',
        'room_type_id' => 999999,
    ], $rules)->validate())->toThrow(ValidationException::class);
});
