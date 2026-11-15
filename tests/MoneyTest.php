<?php

use Lodgekit\Lodgekit;
use Lodgekit\Support\Money;

beforeEach(function () {
    Lodgekit::createProperty([
        'name' => 'Villa Rosa',
        'timezone' => 'Europe/Kyiv',
        'currency' => 'UAH',
        'check_in_hour' => 14,
        'check_out_hour' => 12,
    ]);
});

it('knows the fraction digits and subunit multiplier for currencies', function (string $currency, int $digits, int $multiplier) {
    expect(Money::fractionDigits($currency))->toBe($digits)
        ->and(Money::subunitMultiplier($currency))->toBe($multiplier);
})->with([
    ['UAH', 2, 100],
    ['USD', 2, 100],
    ['EUR', 2, 100],
    ['JPY', 0, 1],
    ['KWD', 3, 1000],
]);

it('converts minor units to display values', function (int $minor, string $currency, string $display) {
    expect(Money::toDisplay($minor, $currency))->toBe($display);
})->with([
    [150000, 'UAH', '1500.00'],
    [0, 'UAH', '0.00'],
    [5000, 'JPY', '5000'],
    [0, 'JPY', '0'],
    [12500, 'KWD', '12.500'],
    [750, 'KWD', '0.750'],
]);

it('converts display values to minor units', function (float | int | string $display, string $currency, int $minor) {
    expect(Money::toMinor($display, $currency))->toBe($minor);
})->with([
    ['1500.00', 'UAH', 150000],
    ['1500', 'UAH', 150000],
    [1500, 'UAH', 150000],
    [1500.5, 'UAH', 150050],
    ['5000', 'JPY', 5000],
    [5000, 'JPY', 5000],
    ['12.500', 'KWD', 12500],
    ['12.5', 'KWD', 12500],
]);

it('uses the property currency when none is specified', function () {
    expect(Money::toDisplay(15000))->toBe('150.00')
        ->and(Money::toMinor('150.00'))->toBe(15000);
});

it('formats money with currency and locale', function () {
    expect(Money::format(150000, 'USD', 'en'))->toContain('1,500.00')
        ->and(Money::format(5000, 'JPY', 'en'))->toContain('5,000')
        ->and(Money::format(150000, 'UAH', 'uk'))->toContain('1')
        ->and(Money::format(150000, 'UAH', 'uk'))->toContain('500');
});

it('can be used as a value object', function () {
    $money = Money::of(15000);

    expect($money->minorUnits)->toBe(15000)
        ->and($money->currency)->toBe('UAH')
        ->and($money->display())->toBe('150.00')
        ->and((string) $money)->toBe(Money::format(15000, 'UAH'));
});
