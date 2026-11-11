<?php

use Lodgekit\LodgekitPlugin;

it('registers the plugin with a stable id', function () {
    expect(LodgekitPlugin::make()->getId())->toBe('lodgekit');
});

it('merges the package config with an empty model map', function () {
    expect(config('lodgekit.models'))->toBe([]);
});
