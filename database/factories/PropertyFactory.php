<?php

declare(strict_types=1);

namespace Lodgekit\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Lodgekit\ModelMap;
use Lodgekit\Models\Property;

/**
 * @extends Factory<Property>
 */
class PropertyFactory extends Factory
{
    protected $model = Property::class;

    /**
     * @return class-string<Property>
     */
    public function modelName(): string
    {
        /** @var class-string<Property> */
        return ModelMap::resolve('property');
    }

    public function definition(): array
    {
        return [
            'name' => 'Villa Rosa',
            'address' => fake()->streetAddress(),
            'timezone' => 'Europe/Kyiv',
            'currency' => 'UAH',
            'check_in_hour' => 14,
            'check_out_hour' => 12,
        ];
    }
}
