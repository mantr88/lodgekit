<?php

use Illuminate\Validation\ValidationException;
use Lodgekit\Exceptions\InvalidModelReplacement;
use Lodgekit\Exceptions\UnknownModel;
use Lodgekit\Lodgekit;
use Lodgekit\ModelMap;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Property;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationAction;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;
use Lodgekit\Tests\Support\AddressRequiredProperty;
use Lodgekit\Tests\Support\CustomProperty;
use Lodgekit\Tests\Support\CustomRoomType;

it('resolves every Lodgekit model to a default class', function () {
    expect(ModelMap::resolve('property'))->toBe(Property::class)
        ->and(ModelMap::resolve('room_type'))->toBe(RoomType::class)
        ->and(ModelMap::resolve('unit'))->toBe(Unit::class)
        ->and(ModelMap::resolve('guest'))->toBe(Guest::class)
        ->and(ModelMap::resolve('reservation'))->toBe(Reservation::class)
        ->and(ModelMap::resolve('reservation_night'))->toBe(ReservationNight::class)
        ->and(ModelMap::resolve('reservation_action'))->toBe(ReservationAction::class)
        ->and(array_keys(config('lodgekit.models')))->toEqualCanonicalizing(ModelMap::keys());
});

it('keeps the defaults of models the host config does not mention', function () {
    config()->set('lodgekit.models', ['property' => CustomProperty::class]);

    expect(ModelMap::resolve('property'))->toBe(CustomProperty::class)
        ->and(ModelMap::resolve('room_type'))->toBe(ModelMap::defaults()['room_type']);
});

it('resolves a replacement that extends the default model', function () {
    config()->set('lodgekit.models.property', CustomProperty::class);
    config()->set('lodgekit.models.room_type', CustomRoomType::class);

    expect(ModelMap::resolve('property'))->toBe(CustomProperty::class)
        ->and(ModelMap::resolve('room_type'))->toBe(CustomRoomType::class);
});

it('refuses a replacement that does not extend the model it replaces', function () {
    config()->set('lodgekit.models.property', stdClass::class);

    expect(fn () => ModelMap::resolve('property'))
        ->toThrow(InvalidModelReplacement::class, 'must extend ' . Property::class);

    config()->set('lodgekit.models.room_type', stdClass::class);

    expect(fn () => ModelMap::resolve('room_type'))
        ->toThrow(InvalidModelReplacement::class, 'must extend ' . RoomType::class);

    config()->set('lodgekit.models.reservation', stdClass::class);

    expect(fn () => ModelMap::resolve('reservation'))
        ->toThrow(InvalidModelReplacement::class, 'must extend ' . Reservation::class);
});

it('refuses an unknown model key', function () {
    ModelMap::resolve('spaceship');
})->throws(UnknownModel::class, 'spaceship');

it('creates the property through the replacement class', function () {
    config()->set('lodgekit.models.property', CustomProperty::class);

    $property = Lodgekit::createProperty([
        'name' => 'Villa Rosa',
        'timezone' => 'Europe/Kyiv',
        'currency' => 'UAH',
        'check_in_hour' => 14,
        'check_out_hour' => 12,
    ]);

    expect($property)->toBeInstanceOf(CustomProperty::class)
        ->and(Lodgekit::property())->toBeInstanceOf(CustomProperty::class);
});

it('validates a new property with the rules of the replacement class', function () {
    config()->set('lodgekit.models.property', AddressRequiredProperty::class);

    Lodgekit::createProperty([
        'name' => 'Villa Rosa',
        'timezone' => 'Europe/Kyiv',
        'currency' => 'UAH',
        'check_in_hour' => 14,
        'check_out_hour' => 12,
    ]);
})->throws(ValidationException::class);

it('validates an update with the rules of the replacement class', function () {
    Lodgekit::createProperty([
        'name' => 'Villa Rosa',
        'timezone' => 'Europe/Kyiv',
        'currency' => 'UAH',
        'check_in_hour' => 14,
        'check_out_hour' => 12,
    ]);

    config()->set('lodgekit.models.property', AddressRequiredProperty::class);

    Lodgekit::updateProperty(['name' => 'Villa Blanca']);
})->throws(ValidationException::class);
