<?php

use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Lodgekit\Enums\DailyOperationsView;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Exceptions\PropertyNotConfigured;
use Lodgekit\Filament\Resources\DailyOperationsResource\Pages\ListDailyOperations;
use Lodgekit\Filament\Resources\ReservationResource\Pages\ListReservations;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Property;
use Lodgekit\Models\Reservation;
use Lodgekit\Support\CurrentProperty;
use Lodgekit\Tests\Support\CustomProperty;
use Lodgekit\Tests\Support\TestUser;

use function Pest\Livewire\livewire;

/**
 * Runs the callback and returns how many queries it sent to the properties table.
 */
function propertyQueriesDuring(Closure $callback): int
{
    $count = 0;

    DB::listen(function ($query) use (&$count): void {
        if (preg_match('/\bfrom\s+[`"]?properties[`"]?(\s|$)/i', $query->sql) === 1) {
            $count++;
        }
    });

    $callback();

    return $count;
}

it('reads the property once per request, however often it is asked for', function () {
    createTestProperty();
    app()->forgetScopedInstances();

    $queries = propertyQueriesDuring(function (): void {
        Lodgekit::property();
        Lodgekit::findProperty();
        Lodgekit::hasProperty();
        Lodgekit::property()->today();
    });

    expect($queries)->toBe(1);
});

it('sees a change made through the model on the next read', function () {
    createTestProperty();
    expect(Lodgekit::property()->name)->toBe('Villa Rosa');

    Lodgekit::updateProperty(['name' => 'Villa Blanca', 'timezone' => 'Europe/Warsaw']);

    expect(Lodgekit::property())
        ->name->toBe('Villa Blanca')
        ->timezone->toBe('Europe/Warsaw');
});

it('sees a save made on another instance of the property', function () {
    createTestProperty();
    expect(Lodgekit::property()->name)->toBe('Villa Rosa');

    Property::query()->firstOrFail()->update(['name' => 'Villa Blanca']);

    expect(Lodgekit::property()->name)->toBe('Villa Blanca');
});

it('does not remember that the property is missing', function () {
    expect(Lodgekit::hasProperty())->toBeFalse();

    createTestProperty();

    expect(Lodgekit::hasProperty())->toBeTrue();
});

it('forgets a deleted property', function () {
    $property = createTestProperty();
    expect(Lodgekit::hasProperty())->toBeTrue();

    $property->delete();

    expect(Lodgekit::hasProperty())->toBeFalse();
    Lodgekit::property();
})->throws(PropertyNotConfigured::class);

it('reads the property again when a new request or queue job starts', function () {
    createTestProperty();
    expect(Lodgekit::property()->name)->toBe('Villa Rosa');

    // A change that bypasses the model, as another process would make it
    DB::table('properties')->update(['name' => 'Villa Blanca']);

    // What Octane does between requests and the queue worker between jobs
    app()->forgetScopedInstances();

    expect(Lodgekit::property()->name)->toBe('Villa Blanca');
});

it('does not let a caller change the remembered property by editing the model it got', function () {
    createTestProperty();

    Lodgekit::property()->timezone = 'Pacific/Kiritimati';

    expect(Lodgekit::property()->timezone)->toBe('Europe/Kyiv');
});

it('follows the property model of the model map', function () {
    createTestProperty();
    expect(Lodgekit::property())->toBeInstanceOf(Property::class);

    config()->set('lodgekit.models.property', CustomProperty::class);

    expect(Lodgekit::property())->toBeInstanceOf(CustomProperty::class);
});

describe('list pages', function () {
    beforeEach(function () {
        Filament::setCurrentPanel('admin');
        $this->actingAs(TestUser::make());
        createTestProperty();
    });

    it('queries the property once on the Reservations list, whatever the page size', function (int $rows) {
        Reservation::factory()->count($rows)->create();
        app(CurrentProperty::class)->forget();

        $queries = propertyQueriesDuring(fn () => livewire(ListReservations::class)->assertSuccessful());

        expect($queries)->toBe(1);
    })->with([3, 12]);

    it('queries the property once in every daily view, whatever the page size', function (DailyOperationsView $view, int $rows) {
        Reservation::factory()->status(ReservationStatus::CheckedIn)->count($rows)->create();
        Filament::setCurrentResourceConfigurationKey($view->value);
        app(CurrentProperty::class)->forget();

        $queries = propertyQueriesDuring(fn () => livewire(ListDailyOperations::class)->assertSuccessful());

        expect($queries)->toBe(1);
    })->with(DailyOperationsView::cases(), [3, 12]);
});
