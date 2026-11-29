<?php

use Illuminate\Support\Arr;
use Lodgekit\LodgekitPlugin;

it('offers a fluent navigation group option', function () {
    $plugin = LodgekitPlugin::make();

    expect($plugin->getNavigationGroup())->toBeNull()
        ->and($plugin->navigationGroup('Stays'))->toBe($plugin)
        ->and($plugin->getNavigationGroup())->toBe('Stays');
});

it('ships the same translation keys in English and Ukrainian', function (string $file) {
    $en = require __DIR__ . "/../resources/lang/en/{$file}";
    $uk = require __DIR__ . "/../resources/lang/uk/{$file}";

    expect(array_keys(Arr::dot($uk)))->toEqualCanonicalizing(array_keys(Arr::dot($en)));
})->with([
    'property.php',
    'room_type.php',
    'unit.php',
    'guest.php',
    'reservation.php',
    'daily_operations.php',
    'demo.php',
]);
