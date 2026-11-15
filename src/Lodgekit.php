<?php

declare(strict_types=1);

namespace Lodgekit;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Lodgekit\Exceptions\PropertyAlreadyConfigured;
use Lodgekit\Exceptions\PropertyNotConfigured;
use Lodgekit\Models\Property;

/**
 * The public PHP entry point of the free edition.
 */
final class Lodgekit
{
    public static function findProperty(): ?Property
    {
        /** @var Property|null */
        return ModelMap::resolve('property')::query()->first();
    }

    public static function hasProperty(): bool
    {
        return self::findProperty() instanceof Property;
    }

    /**
     * @throws PropertyNotConfigured when staff have not set the property up yet
     */
    public static function property(): Property
    {
        return self::findProperty() ?? throw PropertyNotConfigured::make();
    }

    /**
     * Sets the property up. The only way it comes into existence; nothing is seeded or created lazily.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     * @throws PropertyAlreadyConfigured
     */
    public static function createProperty(array $attributes): Property
    {
        /** @var class-string<Property> $model */
        $model = ModelMap::resolve('property');

        $data = Validator::make($attributes, $model::validationRules())->validate();

        if (self::hasProperty()) {
            throw PropertyAlreadyConfigured::make();
        }

        try {
            /** @var Property */
            return $model::query()->create($data);
        } catch (UniqueConstraintViolationException) {
            throw PropertyAlreadyConfigured::make();
        }
    }

    /**
     * Updates the property. Attributes that are left out keep their current value.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     * @throws PropertyNotConfigured
     */
    public static function updateProperty(array $attributes): Property
    {
        $property = self::property();

        /** @var class-string<Property> $model */
        $model = ModelMap::resolve('property');

        $rules = $model::validationRules();

        $data = Validator::make(
            [...$property->only(array_keys($rules)), ...$attributes],
            $rules,
        )->validate();

        if ($data['currency'] !== $property->currency && $property->isCurrencyLocked()) {
            throw ValidationException::withMessages([
                'currency' => __('lodgekit::property.currency_locked'),
            ]);
        }

        $property->update($data);

        return $property;
    }
}
