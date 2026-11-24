<?php

use Filament\Actions\Action;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Lodgekit\Filament\Pages\PropertySettings;
use Lodgekit\Filament\Resources\GuestResource;
use Lodgekit\Filament\Resources\GuestResource\Pages\CreateGuest;
use Lodgekit\Filament\Resources\GuestResource\Pages\EditGuest;
use Lodgekit\Filament\Resources\GuestResource\Pages\ListGuests;
use Lodgekit\Filament\Resources\GuestResource\Pages\ViewGuest;
use Lodgekit\Filament\Resources\GuestResource\RelationManagers\ReservationsRelationManager;
use Lodgekit\ModelMap;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Reservation;
use Lodgekit\Tests\Support\CustomGuest;
use Lodgekit\Tests\Support\DenyGuestPolicy;
use Lodgekit\Tests\Support\TestUser;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');

    $this->actingAs(TestUser::make());
});

it('registers the guest resource in the panel', function () {
    expect(Filament::getCurrentPanel()->getResources())->toContain(GuestResource::class);
});

it('puts the guest resource in the navigation group given to the plugin', function () {
    expect(GuestResource::getNavigationGroup())->toBe('Stays');
});

it('redirects guest pages to the settings page until the property exists', function () {
    $guest = Guest::factory()->create();

    $this->get(GuestResource::getUrl('index'))->assertRedirect(PropertySettings::getUrl());
    $this->get(GuestResource::getUrl('create'))->assertRedirect(PropertySettings::getUrl());
    $this->get(GuestResource::getUrl('edit', ['record' => $guest]))->assertRedirect(PropertySettings::getUrl());
});

it('lets staff open the guest index page once the property exists', function () {
    createTestProperty();

    $this->get(GuestResource::getUrl('index'))->assertSuccessful();
});

it('renders the guest list', function () {
    createTestProperty();

    $guest = Guest::factory()->create([
        'name' => 'John Doe',
        'email' => 'john@example.com',
        'phone' => '+380501234567',
    ]);

    livewire(ListGuests::class)
        ->assertCanSeeTableRecords([$guest]);
});

it('searches guests by name, email, and phone', function () {
    createTestProperty();

    $guest1 = Guest::factory()->create([
        'name' => 'Alice Smith',
        'email' => 'alice@example.com',
        'phone' => '+380501111111',
    ]);

    $guest2 = Guest::factory()->create([
        'name' => 'Bob Jones',
        'email' => 'bob@example.com',
        'phone' => '+380502222222',
    ]);

    // Search by name
    livewire(ListGuests::class)
        ->searchTable('Alice')
        ->assertCanSeeTableRecords([$guest1])
        ->assertCanNotSeeTableRecords([$guest2]);

    // Search by email
    livewire(ListGuests::class)
        ->searchTable('bob@example.com')
        ->assertCanSeeTableRecords([$guest2])
        ->assertCanNotSeeTableRecords([$guest1]);

    // Search by phone
    livewire(ListGuests::class)
        ->searchTable('111111')
        ->assertCanSeeTableRecords([$guest1])
        ->assertCanNotSeeTableRecords([$guest2]);
});

it('creates a guest with required name and optional fields', function () {
    createTestProperty();

    livewire(CreateGuest::class)
        ->fillForm([
            'name' => 'Charlie Brown',
            'email' => 'charlie@example.com',
            'phone' => '+380503333333',
            'notes' => 'Vegetarian breakfast requested.',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $guest = Guest::query()->where('name', 'Charlie Brown')->first();

    expect($guest)->not->toBeNull()
        ->and($guest->email)->toBe('charlie@example.com')
        ->and($guest->phone)->toBe('+380503333333')
        ->and($guest->notes)->toBe('Vegetarian breakfast requested.');
});

it('requires a name to create a guest', function () {
    createTestProperty();

    livewire(CreateGuest::class)
        ->fillForm([
            'name' => '',
            'email' => 'no-name@example.com',
        ])
        ->call('create')
        ->assertHasFormErrors(['name' => 'required']);
});

it('allows creating multiple guests with identical contact details', function () {
    createTestProperty();

    $attributes = [
        'name' => 'John Doe',
        'email' => 'john@example.com',
        'phone' => '+380509999999',
    ];

    livewire(CreateGuest::class)->fillForm($attributes)->call('create')->assertHasNoFormErrors();
    livewire(CreateGuest::class)->fillForm($attributes)->call('create')->assertHasNoFormErrors();

    expect(Guest::query()->where('name', 'John Doe')->count())->toBe(2);
});

it('edits an existing guest', function () {
    createTestProperty();

    $guest = Guest::factory()->create([
        'name' => 'David Copperfield',
        'email' => 'david@example.com',
    ]);

    livewire(EditGuest::class, ['record' => $guest->getKey()])
        ->fillForm([
            'name' => 'David Copperfield Jr.',
            'phone' => '+380507777777',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($guest->fresh())
        ->name->toBe('David Copperfield Jr.')
        ->phone->toBe('+380507777777');
});

it('deletes a guest via table action', function () {
    createTestProperty();

    $guest = Guest::factory()->create();

    livewire(ListGuests::class)
        ->callTableAction('delete', $guest);

    expect(Guest::query()->find($guest->getKey()))->toBeNull();
});

it('deletes a guest via edit page action', function () {
    createTestProperty();

    $guest = Guest::factory()->create();

    livewire(EditGuest::class, ['record' => $guest->getKey()])
        ->callAction('delete');

    expect(Guest::query()->find($guest->getKey()))->toBeNull();
});

it('bulk deletes guests', function () {
    createTestProperty();

    $guests = Guest::factory()->count(3)->create();

    livewire(ListGuests::class)
        ->callTableBulkAction('delete', $guests);

    expect(Guest::query()->count())->toBe(0);
});

it('lists the guest\'s reservations on the guest page', function () {
    createTestProperty();

    $guest = Guest::factory()->create();
    $mine = Reservation::factory()->count(2)->create(['guest_id' => $guest->id]);
    $others = Reservation::factory()->create();

    $this->get(GuestResource::getUrl('view', ['record' => $guest]))->assertSuccessful();

    livewire(ReservationsRelationManager::class, ['ownerRecord' => $guest, 'pageClass' => ViewGuest::class])
        ->assertCanSeeTableRecords($mine)
        ->assertCanNotSeeTableRecords([$others]);
});

it('anonymises a guest from the guest page after a confirmation, keeping their reservations', function () {
    createTestProperty();

    $guest = Guest::factory()->create(['name' => 'Alice Smith', 'email' => 'alice@example.com']);
    $reservation = Reservation::factory()->create(['guest_id' => $guest->id]);

    livewire(ViewGuest::class, ['record' => $guest->getKey()])
        ->assertActionExists('anonymise', fn (Action $action): bool => $action->isConfirmationRequired())
        ->callAction('anonymise')
        ->assertNotified();

    expect($guest->fresh())
        ->isAnonymised()->toBeTrue()
        ->email->toBeNull()
        ->and($reservation->fresh()->guest_id)->toBe($guest->id);
});

it('anonymises a guest from the edit page', function () {
    createTestProperty();

    $guest = Guest::factory()->create();

    livewire(EditGuest::class, ['record' => $guest->getKey()])
        ->callAction('anonymise');

    expect($guest->fresh()->isAnonymised())->toBeTrue();
});

it('shows an anonymised guest under the placeholder name and refuses to edit them', function () {
    createTestProperty();

    $guest = Guest::factory()->create(['name' => 'Alice Smith']);
    $guest->anonymise();

    app()->setLocale('en');

    livewire(ListGuests::class)
        ->assertCanSeeTableRecords([$guest])
        ->assertSee('Anonymised guest')
        ->assertDontSee('Alice Smith');

    livewire(ViewGuest::class, ['record' => $guest->getKey()])
        ->assertSee('Anonymised guest')
        ->assertActionHidden('anonymise')
        ->assertActionHidden('edit');

    expect(GuestResource::canEdit($guest))->toBeFalse();

    $this->get(GuestResource::getUrl('edit', ['record' => $guest]))->assertForbidden();
});

it('leaves access to the guest resource to the host policy', function () {
    expect(GuestResource::canAccess())->toBeTrue()
        ->and(GuestResource::canCreate())->toBeTrue();

    Gate::policy(Guest::class, DenyGuestPolicy::class);

    $guest = Guest::factory()->create();

    expect(GuestResource::canAccess())->toBeFalse()
        ->and(GuestResource::canCreate())->toBeFalse()
        ->and(GuestResource::canEdit($guest))->toBeFalse()
        ->and(GuestResource::canDelete($guest))->toBeFalse();
});

it('translates navigation and model labels in English and Ukrainian', function () {
    app()->setLocale('en');

    expect(GuestResource::getNavigationLabel())->toBe('Guests')
        ->and(GuestResource::getModelLabel())->toBe('Guest')
        ->and(GuestResource::getPluralModelLabel())->toBe('Guests');

    app()->setLocale('uk');

    expect(GuestResource::getNavigationLabel())->toBe('Гості')
        ->and(GuestResource::getModelLabel())->toBe('Гість')
        ->and(GuestResource::getPluralModelLabel())->toBe('Гості');
});

it('creates the replacement model when one is configured in the model map', function () {
    createTestProperty();

    config()->set('lodgekit.models.guest', CustomGuest::class);

    livewire(CreateGuest::class)
        ->fillForm([
            'name' => 'Custom Model Guest',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    /** @var class-string<Guest> $guestModel */
    $guestModel = ModelMap::resolve('guest');
    $created = $guestModel::query()->where('name', 'Custom Model Guest')->first();

    expect($created)->toBeInstanceOf(CustomGuest::class);
});
