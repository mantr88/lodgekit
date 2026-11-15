<?php

use Filament\Facades\Filament;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Lodgekit\Filament\Pages\PropertySettings;
use Lodgekit\Filament\Resources\RoomTypeResource;
use Lodgekit\Filament\Resources\RoomTypeResource\Pages\CreateRoomType;
use Lodgekit\Filament\Resources\RoomTypeResource\Pages\EditRoomType;
use Lodgekit\Filament\Resources\RoomTypeResource\Pages\ListRoomTypes;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;
use Lodgekit\Tests\Support\CustomRoomType;
use Lodgekit\Tests\Support\TestUser;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');

    $this->actingAs(TestUser::make());
});

it('registers the resource in the panel', function () {
    expect(Filament::getCurrentPanel()->getResources())->toContain(RoomTypeResource::class);
});

it('redirects to property settings if property is not configured', function () {
    $this->get(RoomTypeResource::getUrl('index'))->assertRedirect(PropertySettings::getUrl());
});

it('renders the room types index page when property is configured', function () {
    createTestProperty();

    $this->get(RoomTypeResource::getUrl('index'))->assertSuccessful();
});

it('lists room types in the table', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create([
        'name' => 'Superior King',
        'max_adults' => 2,
        'max_occupancy' => 3,
        'base_price' => 150000,
    ]);

    livewire(ListRoomTypes::class)
        ->assertCanSeeTableRecords([$roomType]);
});

it('creates a room type and converts display price to minor units', function () {
    createTestProperty();

    livewire(CreateRoomType::class)
        ->fillForm([
            'name' => 'Deluxe Suite',
            'max_adults' => 2,
            'max_occupancy' => 4,
            'base_price' => '250.00',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    /** @var RoomType $roomType */
    $roomType = RoomType::query()->where('name', 'Deluxe Suite')->first();

    expect($roomType)->not->toBeNull()
        ->and($roomType->max_adults)->toBe(2)
        ->and($roomType->max_occupancy)->toBe(4)
        ->and($roomType->base_price)->toBe(25000);
});

it('validates room type inputs on create', function (string $field, mixed $value, string $rule) {
    createTestProperty();

    livewire(CreateRoomType::class)
        ->fillForm([
            'name' => 'Standard Room',
            'max_adults' => 2,
            'max_occupancy' => 2,
            'base_price' => '100.00',
            $field => $value,
        ])
        ->call('create')
        ->assertHasFormErrors([$field => $rule]);
})->with([
    ['name', '', 'required'],
    ['max_adults', 0, 'min'],
    ['max_occupancy', 1, 'gte'],
    ['base_price', -10, 'min'],
]);

it('edits a room type and displays converted base price', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create([
        'name' => 'Standard Double',
        'max_adults' => 2,
        'max_occupancy' => 2,
        'base_price' => 12000,
    ]);

    livewire(EditRoomType::class, ['record' => $roomType->getKey()])
        ->assertFormSet([
            'name' => 'Standard Double',
            'max_adults' => 2,
            'max_occupancy' => 2,
            'base_price' => '120.00',
        ])
        ->fillForm([
            'name' => 'Standard Double Renovated',
            'base_price' => '150.50',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($roomType->fresh())
        ->name->toBe('Standard Double Renovated')
        ->base_price->toBe(15050);
});

it('can delete a room type from the edit page', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create();

    livewire(EditRoomType::class, ['record' => $roomType->getKey()])
        ->callAction('delete');

    expect(RoomType::query()->count())->toBe(0);
});

it('can delete a room type without units via table action', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create();

    livewire(ListRoomTypes::class)
        ->callTableAction('delete', $roomType);

    expect(RoomType::query()->count())->toBe(0);
});

it('does not delete a room type with units via table action and shows notification', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create();
    Unit::factory()->create(['room_type_id' => $roomType->id]);

    livewire(ListRoomTypes::class)
        ->callTableAction('delete', $roomType)
        ->assertNotified(__('lodgekit::room_type.notifications.cannot_delete_with_units'));

    expect(RoomType::query()->whereKey($roomType->getKey())->exists())->toBeTrue();
});

it('does not delete a room type with units from the edit page and shows notification', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create();
    Unit::factory()->create(['room_type_id' => $roomType->id]);

    livewire(EditRoomType::class, ['record' => $roomType->getKey()])
        ->callAction('delete')
        ->assertNotified(__('lodgekit::room_type.notifications.cannot_delete_with_units'));

    expect(RoomType::query()->whereKey($roomType->getKey())->exists())->toBeTrue();
});

it('does not bulk delete room types with units and shows notification', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create();
    Unit::factory()->create(['room_type_id' => $roomType->id]);

    livewire(ListRoomTypes::class)
        ->callTableBulkAction('delete', [$roomType])
        ->assertNotified(__('lodgekit::room_type.notifications.cannot_delete_with_units'));

    expect(RoomType::query()->whereKey($roomType->getKey())->exists())->toBeTrue();
});

it('puts the resource in the navigation group given to the plugin', function () {
    expect(RoomTypeResource::getNavigationGroup())->toBe('Stays');
});

it('translates navigation and model labels in English and Ukrainian', function () {
    expect(RoomTypeResource::getNavigationLabel())->toBe(__('lodgekit::room_type.navigation_label', locale: 'en'))
        ->and(RoomTypeResource::getModelLabel())->toBe(__('lodgekit::room_type.model_label', locale: 'en'))
        ->and(RoomTypeResource::getPluralModelLabel())->toBe(__('lodgekit::room_type.plural_model_label', locale: 'en'));

    app()->setLocale('uk');

    expect(RoomTypeResource::getNavigationLabel())->toBe(__('lodgekit::room_type.navigation_label', locale: 'uk'))
        ->and(RoomTypeResource::getModelLabel())->toBe(__('lodgekit::room_type.model_label', locale: 'uk'))
        ->and(RoomTypeResource::getPluralModelLabel())->toBe(__('lodgekit::room_type.plural_model_label', locale: 'uk'))
        ->and(RoomTypeResource::getNavigationLabel())->not->toBe(__('lodgekit::room_type.navigation_label', locale: 'en'));
});

it('leaves access to the room type resource to the host policy', function () {
    createTestProperty();

    Gate::policy(RoomType::class, DenyRoomTypePolicy::class);

    expect(RoomTypeResource::canAccess())->toBeFalse()
        ->and(RoomTypeResource::canCreate())->toBeFalse();
});

it('creates the replacement model when one is configured in model map', function () {
    createTestProperty();

    config()->set('lodgekit.models.room_type', CustomRoomType::class);

    livewire(CreateRoomType::class)
        ->fillForm([
            'name' => 'Custom Suite',
            'max_adults' => 2,
            'max_occupancy' => 2,
            'base_price' => '100.00',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(CustomRoomType::query()->where('name', 'Custom Suite')->first())
        ->toBeInstanceOf(CustomRoomType::class);
});

class DenyRoomTypePolicy
{
    public function viewAny(?User $user): bool
    {
        return false;
    }

    public function create(?User $user): bool
    {
        return false;
    }

    public function update(?User $user, RoomType $roomType): bool
    {
        return false;
    }

    public function delete(?User $user, RoomType $roomType): bool
    {
        return false;
    }
}
