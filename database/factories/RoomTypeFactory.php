<?php

declare(strict_types=1);

namespace Lodgekit\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Lodgekit\ModelMap;
use Lodgekit\Models\RoomType;

/**
 * @extends Factory<RoomType>
 */
class RoomTypeFactory extends Factory
{
    protected $model = RoomType::class;

    public function modelName(): string
    {
        /** @var class-string<RoomType> */
        return ModelMap::resolve('room_type');
    }

    public function definition(): array
    {
        return [
            'name' => 'Standard Double',
            'max_adults' => 2,
            'max_occupancy' => 2,
            'base_price' => 10000,
        ];
    }
}
