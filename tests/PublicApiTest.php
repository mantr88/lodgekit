<?php

use Illuminate\Database\Eloquent\Collection;
use Lodgekit\AvailabilityService;
use Lodgekit\Lodgekit;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;
use Lodgekit\QuoteService;
use Lodgekit\Services\AvailabilityService as AvailabilityNamespaceService;
use Lodgekit\Services\QuoteService as QuoteNamespaceService;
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

it('provides access to AvailabilityService and QuoteService via Lodgekit entry point', function () {
    expect(Lodgekit::availability())->toBeInstanceOf(AvailabilityNamespaceService::class)
        ->and(Lodgekit::quote())->toBeInstanceOf(QuoteNamespaceService::class);
});

it('resolves both root and Services namespaces for services', function () {
    expect(app(AvailabilityService::class))->toBeInstanceOf(AvailabilityNamespaceService::class)
        ->and(app(AvailabilityNamespaceService::class))->toBeInstanceOf(AvailabilityService::class)
        ->and(app(QuoteService::class))->toBeInstanceOf(QuoteNamespaceService::class)
        ->and(app(QuoteNamespaceService::class))->toBeInstanceOf(QuoteService::class);
});

it('exposes availability and quote helper methods on Lodgekit', function () {
    $roomType = RoomType::factory()->create(['base_price' => 100000]);
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);

    expect(Lodgekit::isUnitFree($unit, '2026-06-01', '2026-06-05'))->toBeTrue();

    $free = Lodgekit::freeUnits($roomType, '2026-06-01', '2026-06-05');
    expect($free)->toBeInstanceOf(Collection::class)
        ->and($free->pluck('id')->all())->toBe([$unit->id]);

    $quote = Lodgekit::quoteRoomType($roomType, '2026-06-01', '2026-06-05');
    expect($quote)->toBeInstanceOf(Money::class)
        ->and($quote->minorUnits)->toBe(400000);
});
