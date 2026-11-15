<?php

declare(strict_types=1);

namespace Lodgekit\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Lodgekit\ModelMap;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;

/**
 * @extends Factory<Unit>
 */
class UnitFactory extends Factory
{
    protected $model = Unit::class;

    public function modelName(): string
    {
        /** @var class-string<Unit> */
        return ModelMap::resolve('unit');
    }

    public function definition(): array
    {
        /** @var class-string<RoomType> $roomTypeClass */
        $roomTypeClass = ModelMap::resolve('room_type');

        return [
            'name' => 'Unit ' . fake()->unique()->numerify('###'),
            'room_type_id' => $roomTypeClass::factory(),
            'is_withdrawn' => false,
        ];
    }

    public function withdrawn(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_withdrawn' => true,
        ]);
    }
}
