<?php

use Filament\Facades\Filament;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Gate;
use Lodgekit\Filament\Pages\PropertySettings;
use Lodgekit\Filament\Resources\UnitResource;
use Lodgekit\Filament\Resources\UnitResource\Pages\CreateUnit;
use Lodgekit\Filament\Resources\UnitResource\Pages\EditUnit;
use Lodgekit\Filament\Resources\UnitResource\Pages\ListUnits;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;
use Lodgekit\Tests\Support\CustomUnit;
use Lodgekit\Tests\Support\TestUser;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');

    $this->actingAs(TestUser::make());
});

it('registers the unit resource in the panel', function () {
    expect(Filament::getCurrentPanel()->getResources())->toContain(UnitResource::class);
});

it('redirects to property settings if property is not configured', function () {
    $this->get(UnitResource::getUrl('index'))->assertRedirect(PropertySettings::getUrl());
});

it('renders the units index page when property is configured', function () {
    createTestProperty();

    $this->get(UnitResource::getUrl('index'))->assertSuccessful();
});

it('puts the resource in the navigation group given to the plugin', function () {
    expect(UnitResource::getNavigationGroup())->toBe('Stays');
});

it('translates navigation and model labels in English and Ukrainian', function () {
    expect(UnitResource::getNavigationLabel())->toBe(__('lodgekit::unit.navigation_label', locale: 'en'))
        ->and(UnitResource::getModelLabel())->toBe(__('lodgekit::unit.model_label', locale: 'en'))
        ->and(UnitResource::getPluralModelLabel())->toBe(__('lodgekit::unit.plural_model_label', locale: 'en'));

    app()->setLocale('uk');

    expect(UnitResource::getNavigationLabel())->toBe(__('lodgekit::unit.navigation_label', locale: 'uk'))
        ->and(UnitResource::getModelLabel())->toBe(__('lodgekit::unit.model_label', locale: 'uk'))
        ->and(UnitResource::getPluralModelLabel())->toBe(__('lodgekit::unit.plural_model_label', locale: 'uk'))
        ->and(UnitResource::getNavigationLabel())->not->toBe(__('lodgekit::unit.navigation_label', locale: 'en'));
});

it('lists units in the table and visibly marks withdrawn units', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create(['name' => 'Deluxe Suite']);
    $activeUnit = Unit::factory()->create(['name' => '101', 'room_type_id' => $roomType->id, 'is_withdrawn' => false]);
    $withdrawnUnit = Unit::factory()->withdrawn()->create(['name' => '102', 'room_type_id' => $roomType->id]);

    livewire(ListUnits::class)
        ->assertCanSeeTableRecords([$activeUnit, $withdrawnUnit])
        ->assertTableColumnStateSet('is_withdrawn', false, $activeUnit)
        ->assertTableColumnStateSet('is_withdrawn', true, $withdrawnUnit)
        ->assertTableColumnFormattedStateSet('is_withdrawn', __('lodgekit::unit.status.on_sale'), $activeUnit)
        ->assertTableColumnFormattedStateSet('is_withdrawn', __('lodgekit::unit.status.withdrawn'), $withdrawnUnit);
});

it('runs as many queries for the unit list with many rows as with 1', function () {
    createTestProperty();
    $roomType = RoomType::factory()->create();
    $list = fn () => livewire(ListUnits::class);
    // Nothing refers to it, so both reasons against deleting it have to be ruled out
    Unit::factory()->create(['room_type_id' => $roomType->id]);

    $list(); // Warms up what is loaded only once, such as the property
    $forOne = countQueries($list);

    Unit::factory()->count(5)->create(['room_type_id' => $roomType->id]);
    Reservation::factory()->create(['unit_id' => Unit::factory()->create(['room_type_id' => $roomType->id])->id]);

    expect(countQueries($list))->toBe($forOne);
});

it('creates a unit with name and room type', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create();

    livewire(CreateUnit::class)
        ->fillForm([
            'name' => 'Room 201',
            'room_type_id' => $roomType->id,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $unit = Unit::query()->where('name', 'Room 201')->first();

    expect($unit)->not->toBeNull()
        ->and($unit->room_type_id)->toBe($roomType->id)
        ->and($unit->isWithdrawn())->toBeFalse();
});

it('validates unit inputs on create', function (string $field, mixed $value, string $rule) {
    createTestProperty();

    $roomType = RoomType::factory()->create();

    livewire(CreateUnit::class)
        ->fillForm([
            'name' => 'Room 202',
            'room_type_id' => $roomType->id,
            $field => $value,
        ])
        ->call('create')
        ->assertHasFormErrors([$field => $rule]);
})->with([
    ['name', '', 'required'],
    ['room_type_id', '', 'required'],
]);

it('enforces unique name within property on create', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create();
    Unit::factory()->create(['name' => 'Room 203', 'room_type_id' => $roomType->id]);

    livewire(CreateUnit::class)
        ->fillForm([
            'name' => 'Room 203',
            'room_type_id' => $roomType->id,
        ])
        ->call('create')
        ->assertHasFormErrors(['name' => 'unique']);
});

it('edits an existing unit and ignores self on unique name check', function () {
    createTestProperty();

    $roomType1 = RoomType::factory()->create();
    $roomType2 = RoomType::factory()->create();
    $unit = Unit::factory()->create(['name' => 'Room 204', 'room_type_id' => $roomType1->id]);

    livewire(EditUnit::class, ['record' => $unit->getKey()])
        ->assertFormSet([
            'name' => 'Room 204',
            'room_type_id' => $roomType1->id,
        ])
        ->fillForm([
            'name' => 'Room 204-B',
            'room_type_id' => $roomType2->id,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($unit->fresh())
        ->name->toBe('Room 204-B')
        ->room_type_id->toBe($roomType2->id);
});

it('can delete a unit via table action', function () {
    createTestProperty();

    $unit = Unit::factory()->create();

    livewire(ListUnits::class)
        ->callTableAction('delete', $unit);

    expect(Unit::query()->count())->toBe(0);
});

it('can delete a unit from the edit page', function () {
    createTestProperty();

    $unit = Unit::factory()->create();

    livewire(EditUnit::class, ['record' => $unit->getKey()])
        ->callAction('delete');

    expect(Unit::query()->count())->toBe(0);
});

it('bulk deletes units', function () {
    createTestProperty();

    $units = Unit::factory()->count(3)->create();

    livewire(ListUnits::class)
        ->callTableBulkAction('delete', $units);

    expect(Unit::query()->count())->toBe(0);
});

it('withdraws a unit via table action', function () {
    createTestProperty();

    $unit = Unit::factory()->create(['is_withdrawn' => false]);

    livewire(ListUnits::class)
        ->assertTableActionVisible('withdraw', $unit)
        ->assertTableActionHidden('returnToSale', $unit)
        ->callTableAction('withdraw', $unit);

    expect($unit->fresh()->isWithdrawn())->toBeTrue();
});

it('returns a unit to sale via table action', function () {
    createTestProperty();

    $unit = Unit::factory()->withdrawn()->create();

    livewire(ListUnits::class)
        ->assertTableActionVisible('returnToSale', $unit)
        ->assertTableActionHidden('withdraw', $unit)
        ->callTableAction('returnToSale', $unit);

    expect($unit->fresh()->isWithdrawn())->toBeFalse();
});

it('withdraws and returns a unit to sale via edit page action', function () {
    createTestProperty();

    $unit = Unit::factory()->create(['is_withdrawn' => false]);

    livewire(EditUnit::class, ['record' => $unit->getKey()])
        ->assertActionVisible('withdraw')
        ->assertActionHidden('returnToSale')
        ->callAction('withdraw');

    expect($unit->fresh()->isWithdrawn())->toBeTrue();

    livewire(EditUnit::class, ['record' => $unit->getKey()])
        ->assertActionVisible('returnToSale')
        ->assertActionHidden('withdraw')
        ->callAction('returnToSale');

    expect($unit->fresh()->isWithdrawn())->toBeFalse();
});

it('filters table by room type', function () {
    createTestProperty();

    $typeA = RoomType::factory()->create(['name' => 'Type A']);
    $typeB = RoomType::factory()->create(['name' => 'Type B']);

    $unitA = Unit::factory()->create(['name' => 'Unit A', 'room_type_id' => $typeA->id]);
    $unitB = Unit::factory()->create(['name' => 'Unit B', 'room_type_id' => $typeB->id]);

    livewire(ListUnits::class)
        ->filterTable('room_type', $typeA)
        ->assertCanSeeTableRecords([$unitA])
        ->assertCanNotSeeTableRecords([$unitB]);
});

it('filters table by withdrawn status', function () {
    createTestProperty();

    $activeUnit = Unit::factory()->create(['name' => 'Active 1', 'is_withdrawn' => false]);
    $withdrawnUnit = Unit::factory()->withdrawn()->create(['name' => 'Withdrawn 1']);

    livewire(ListUnits::class)
        ->filterTable('withdrawn', true)
        ->assertCanSeeTableRecords([$withdrawnUnit])
        ->assertCanNotSeeTableRecords([$activeUnit])
        ->filterTable('withdrawn', false)
        ->assertCanSeeTableRecords([$activeUnit])
        ->assertCanNotSeeTableRecords([$withdrawnUnit]);
});

it('leaves access to the unit resource to the host policy', function () {
    createTestProperty();

    Gate::policy(Unit::class, DenyUnitPolicy::class);

    expect(UnitResource::canAccess())->toBeFalse()
        ->and(UnitResource::canCreate())->toBeFalse();
});

it('creates the replacement model when one is configured in model map', function () {
    createTestProperty();

    config()->set('lodgekit.models.unit', CustomUnit::class);

    $roomType = RoomType::factory()->create();

    livewire(CreateUnit::class)
        ->fillForm([
            'name' => 'Custom Unit 1',
            'room_type_id' => $roomType->id,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(CustomUnit::query()->where('name', 'Custom Unit 1')->first())
        ->toBeInstanceOf(CustomUnit::class);
});

it('hides withdraw and returnToSale actions when update policy denies update', function () {
    createTestProperty();

    Gate::policy(Unit::class, ViewOnlyUnitPolicy::class);

    $roomType = RoomType::factory()->create();
    $activeUnit = Unit::factory()->create(['name' => 'Active Unit', 'room_type_id' => $roomType->id, 'is_withdrawn' => false]);
    $withdrawnUnit = Unit::factory()->withdrawn()->create(['name' => 'Withdrawn Unit', 'room_type_id' => $roomType->id]);

    livewire(ListUnits::class)
        ->assertTableActionHidden('withdraw', $activeUnit)
        ->assertTableActionHidden('returnToSale', $activeUnit)
        ->assertTableActionHidden('withdraw', $withdrawnUnit)
        ->assertTableActionHidden('returnToSale', $withdrawnUnit);
});

class ViewOnlyUnitPolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function create(?User $user): bool
    {
        return false;
    }

    public function update(?User $user, Unit $unit): bool
    {
        return false;
    }

    public function delete(?User $user, Unit $unit): bool
    {
        return false;
    }
}

class DenyUnitPolicy
{
    public function viewAny(?User $user): bool
    {
        return false;
    }

    public function create(?User $user): bool
    {
        return false;
    }

    public function update(?User $user, Unit $unit): bool
    {
        return false;
    }

    public function delete(?User $user, Unit $unit): bool
    {
        return false;
    }
}
