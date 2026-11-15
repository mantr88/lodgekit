<?php

use Illuminate\Support\Arr;
use Lodgekit\LodgekitPlugin;

it('offers a fluent navigation group option', function () {
    $plugin = LodgekitPlugin::make();

    expect($plugin->getNavigationGroup())->toBeNull()
        ->and($plugin->navigationGroup('Stays'))->toBe($plugin)
        ->and($plugin->getNavigationGroup())->toBe('Stays');
});

it('ships the same translation keys in English and Ukrainian', function () {
    $en = require __DIR__ . '/../resources/lang/en/property.php';
    $uk = require __DIR__ . '/../resources/lang/uk/property.php';

    expect(array_keys(Arr::dot($uk)))->toEqualCanonicalizing(array_keys(Arr::dot($en)));
});
