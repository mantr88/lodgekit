<?php

namespace Lodgekit\Tests\Support;

use Lodgekit\Models\Property;

class AddressRequiredProperty extends Property
{
    public static function validationRules(): array
    {
        return [
            ...parent::validationRules(),
            'address' => ['required', 'string', 'max:255'],
        ];
    }
}
