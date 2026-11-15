<?php

declare(strict_types=1);

namespace Lodgekit\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Lodgekit\ModelMap;
use Lodgekit\Models\Guest;

/**
 * @extends Factory<Guest>
 */
class GuestFactory extends Factory
{
    /**
     * @return class-string<Guest>
     */
    public function modelName(): string
    {
        /** @var class-string<Guest> */
        return ModelMap::resolve('guest');
    }

    /**
     * @return array<model-property<Guest>, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->safeEmail(),
            'phone' => fake()->phoneNumber(),
            'notes' => fake()->sentence(),
        ];
    }
}
