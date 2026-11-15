<?php

use Lodgekit\Support\Currencies;

it('lists currency codes and options from ICU', function () {
    expect(Currencies::codes())->toContain('USD', 'EUR', 'UAH', 'JPY')
        ->and(Currencies::options())->toHaveKey('UAH');
});
