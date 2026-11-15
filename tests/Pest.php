<?php

use Lodgekit\Lodgekit;
use Lodgekit\Models\Property;
use Lodgekit\Tests\TestCase;

uses(TestCase::class)->in(__DIR__);

function createTestProperty(): Property
{
    return Lodgekit::createProperty([
        'name' => 'Villa Rosa',
        'timezone' => 'Europe/Kyiv',
        'currency' => 'UAH',
        'check_in_hour' => 14,
        'check_out_hour' => 12,
    ]);
}
