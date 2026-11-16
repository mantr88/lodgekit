<?php

use Lodgekit\AvailabilityService;
use Lodgekit\Lodgekit;
use Lodgekit\QuoteService;

beforeEach(function () {
    Lodgekit::createProperty([
        'name' => 'Villa Rosa',
        'timezone' => 'Europe/Kyiv',
        'currency' => 'UAH',
        'check_in_hour' => 14,
        'check_out_hour' => 12,
    ]);
});

it('provides access to AvailabilityService and QuoteService via Lodgekit entry point', function () {
    expect(Lodgekit::availability())->toBeInstanceOf(AvailabilityService::class)
        ->and(Lodgekit::quote())->toBeInstanceOf(QuoteService::class);
});
