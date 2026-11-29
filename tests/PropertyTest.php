<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lodgekit\Exceptions\PropertyAlreadyConfigured;
use Lodgekit\Exceptions\PropertyNotConfigured;
use Lodgekit\Lodgekit;

function propertyAttributes(array $overrides = []): array
{
    return [
        'name' => 'Villa Rosa',
        'address' => '12 Lime Street, Lviv',
        'timezone' => 'Europe/Kyiv',
        'currency' => 'UAH',
        'check_in_hour' => 14,
        'check_out_hour' => 12,
        ...$overrides,
    ];
}

it('has no property until it is set up explicitly', function () {
    expect(Lodgekit::hasProperty())->toBeFalse();
});

it('throws a clear exception outside the panel while the property is not configured', function () {
    Lodgekit::property();
})->throws(PropertyNotConfigured::class, 'not configured');

it('stores name, address, time zone, currency and check-in and check-out hours', function () {
    $property = Lodgekit::createProperty(propertyAttributes());

    expect(Lodgekit::hasProperty())->toBeTrue()
        ->and(Lodgekit::property()->is($property))->toBeTrue()
        ->and($property->fresh())
        ->name->toBe('Villa Rosa')
        ->address->toBe('12 Lime Street, Lviv')
        ->timezone->toBe('Europe/Kyiv')
        ->currency->toBe('UAH')
        ->check_in_hour->toBe(14)
        ->check_out_hour->toBe(12);
});

it('does not fill in a time zone or currency on its own', function (string $missing) {
    Lodgekit::createProperty(propertyAttributes([$missing => null]));
})->with(['timezone', 'currency'])->throws(ValidationException::class);

it('rejects an unknown time zone or currency', function (string $field, string $value) {
    Lodgekit::createProperty(propertyAttributes([$field => $value]));
})->with([
    'time zone' => ['timezone', 'Mars/Olympus'],
    'currency' => ['currency', 'XXQ'],
    'lowercase currency' => ['currency', 'uah'],
])->throws(ValidationException::class);

it('rejects check-in and check-out hours outside a day', function (string $field, int $hour) {
    Lodgekit::createProperty(propertyAttributes([$field => $hour]));
})->with([
    ['check_in_hour', 24],
    ['check_out_hour', -1],
])->throws(ValidationException::class);

it('never holds more than one property', function () {
    Lodgekit::createProperty(propertyAttributes());

    Lodgekit::createProperty(propertyAttributes(['name' => 'Second']));
})->throws(PropertyAlreadyConfigured::class);

it('refuses a second property at the database level', function () {
    Lodgekit::createProperty(propertyAttributes());

    try {
        DB::table('properties')->insert([
            'id' => 2,
            'name' => 'Second',
            'timezone' => 'Europe/Kyiv',
            'currency' => 'UAH',
            'check_in_hour' => 14,
            'check_out_hour' => 12,
        ]);
        $this->fail('Expected the database to refuse a second property.');
    } catch (QueryException $e) {
        // SQLite raises the trigger message; MySQL and Postgres name the CHECK constraint.
        expect($e->getMessage())->toMatch('/exactly one property|properties_single_row/');
    }
})->group('db-sensitive');

it('refuses a duplicate property row at the database level', function () {
    Lodgekit::createProperty(propertyAttributes());

    DB::table('properties')->insert([
        'id' => 1,
        'name' => 'Second',
        'timezone' => 'Europe/Kyiv',
        'currency' => 'UAH',
        'check_in_hour' => 14,
        'check_out_hour' => 12,
    ]);
})->throws(UniqueConstraintViolationException::class)->group('db-sensitive');

it('updates the property', function () {
    Lodgekit::createProperty(propertyAttributes());

    Lodgekit::updateProperty(propertyAttributes(['name' => 'Villa Blanca', 'timezone' => 'Europe/Warsaw']));

    expect(Lodgekit::property())
        ->name->toBe('Villa Blanca')
        ->timezone->toBe('Europe/Warsaw');
});

it('cannot update a property that does not exist', function () {
    Lodgekit::updateProperty(propertyAttributes());
})->throws(PropertyNotConfigured::class);

it('computes today in the time zone of the property', function () {
    Lodgekit::createProperty(propertyAttributes(['timezone' => 'Pacific/Kiritimati']));

    $this->travelTo(CarbonImmutable::parse('2026-03-10 12:00:00', 'UTC'));

    expect(Lodgekit::property()->today()->toDateString())->toBe('2026-03-11');

    Lodgekit::updateProperty(propertyAttributes(['timezone' => 'Pacific/Pago_Pago']));

    expect(Lodgekit::property()->today()->toDateString())->toBe('2026-03-10');
});

it('does not lock the currency while no reservation exists', function () {
    expect(Lodgekit::createProperty(propertyAttributes())->isCurrencyLocked())->toBeFalse();
});
