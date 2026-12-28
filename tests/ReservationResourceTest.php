<?php

use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Lodgekit\AvailabilityService;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Filament\Pages\PropertySettings;
use Lodgekit\Filament\Resources\GuestResource;
use Lodgekit\Filament\Resources\GuestResource\Pages\EditGuest;
use Lodgekit\Filament\Resources\GuestResource\Pages\ListGuests;
use Lodgekit\Filament\Resources\ReservationResource;
use Lodgekit\Filament\Resources\ReservationResource\Pages\CreateReservation;
use Lodgekit\Filament\Resources\ReservationResource\Pages\EditReservation;
use Lodgekit\Filament\Resources\ReservationResource\Pages\ListReservations;
use Lodgekit\Filament\Resources\ReservationResource\Pages\ViewReservation;
use Lodgekit\Filament\Resources\RoomTypeResource;
use Lodgekit\Filament\Resources\RoomTypeResource\Pages\EditRoomType;
use Lodgekit\Filament\Resources\RoomTypeResource\Pages\ListRoomTypes;
use Lodgekit\Filament\Resources\UnitResource;
use Lodgekit\Filament\Resources\UnitResource\Pages\EditUnit;
use Lodgekit\Filament\Resources\UnitResource\Pages\ListUnits;
use Lodgekit\ModelMap;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;
use Lodgekit\Support\Money;
use Lodgekit\Tests\Support\AllowAllPolicy;
use Lodgekit\Tests\Support\ReservationModalsPage;
use Lodgekit\Tests\Support\TestUser;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');

    $this->actingAs(TestUser::make());
});

it('registers the reservation resource in the panel', function () {
    expect(Filament::getCurrentPanel()->getResources())->toContain(ReservationResource::class);
});

it('redirects to property settings if property is not configured', function () {
    $this->get(ReservationResource::getUrl('index'))->assertRedirect(PropertySettings::getUrl());
});

it('renders the list, create, view and edit pages', function () {
    createTestProperty();
    $reservation = Reservation::factory()->create();

    $this->get(ReservationResource::getUrl('index'))->assertSuccessful();
    $this->get(ReservationResource::getUrl('create'))->assertSuccessful();
    $this->get(ReservationResource::getUrl('view', ['record' => $reservation]))->assertSuccessful();
    $this->get(ReservationResource::getUrl('edit', ['record' => $reservation]))->assertSuccessful();
});

it('translates labels in English and Ukrainian', function () {
    expect(ReservationResource::getNavigationLabel())->toBe(__('lodgekit::reservation.navigation_label', locale: 'en'));

    app()->setLocale('uk');

    expect(ReservationResource::getNavigationLabel())->toBe(__('lodgekit::reservation.navigation_label', locale: 'uk'))
        ->and(ReservationResource::getNavigationLabel())->not->toBe(__('lodgekit::reservation.navigation_label', locale: 'en'))
        ->and(ReservationResource::statusLabel(ReservationStatus::NoShow))->toBe(__('lodgekit::reservation.status.no_show', locale: 'uk'));
});

it('creates a reservation on a chosen free unit with the nightly rate in display units', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create(['max_adults' => 2, 'max_occupancy' => 3, 'base_price' => 100000]);
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $guest = Guest::factory()->create();

    livewire(CreateReservation::class)
        ->fillForm([
            'guest_id' => $guest->id,
            'status' => 'pending',
            'room_type_id' => $roomType->id,
            'arrival_date' => '2026-06-01',
            'departure_date' => '2026-06-04',
            'adults' => 2,
            'children' => 1,
            'unit_id' => $unit->id,
            'nightly_rate' => '1200',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $reservation = Reservation::query()->firstOrFail();

    expect($reservation->unit_id)->toBe($unit->id)
        ->and($reservation->guest_id)->toBe($guest->id)
        ->and($reservation->status)->toBe(ReservationStatus::Pending)
        ->and($reservation->nightly_rate)->toBe(120000)
        ->and($reservation->nights)->toBe(3)
        ->and($reservation->total)->toBe(360000)
        ->and($reservation->adults)->toBe(2)
        ->and($reservation->children)->toBe(1)
        ->and($reservation->created_by_type)->toBe(TestUser::class)
        ->and(ReservationNight::query()->where('reservation_id', $reservation->id)->count())->toBe(3);
});

it('lets staff create the guest inline', function () {
    createTestProperty();

    livewire(CreateReservation::class)
        ->callFormComponentAction('guest_id', 'createOption', data: ['name' => 'Inline Guest', 'phone' => '+380501112233']);

    expect(Guest::query()->where('name', 'Inline Guest')->exists())->toBeTrue();
});

it('offers only the free units of the room type that fit the party size', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create(['max_adults' => 2, 'max_occupancy' => 2]);
    $otherType = RoomType::factory()->create();
    $free = Unit::factory()->create(['name' => 'Free', 'room_type_id' => $roomType->id]);
    $taken = Unit::factory()->create(['name' => 'Taken', 'room_type_id' => $roomType->id]);
    $withdrawn = Unit::factory()->withdrawn()->create(['name' => 'Withdrawn', 'room_type_id' => $roomType->id]);
    Unit::factory()->create(['name' => 'Other type', 'room_type_id' => $otherType->id]);
    Reservation::factory()->create(['unit_id' => $taken->id, 'arrival_date' => '2026-06-02', 'departure_date' => '2026-06-04']);

    $state = [
        'room_type_id' => $roomType->id,
        'arrival_date' => '2026-06-03',
        'departure_date' => '2026-06-05',
        'adults' => 2,
        'children' => 0,
    ];

    livewire(CreateReservation::class)
        ->fillForm($state)
        ->assertFormFieldExists('unit_id', fn (Select $field): bool => $field->getOptions() === [$free->id => 'Free'])
        ->fillForm([...$state, 'departure_date' => '2026-06-02', 'arrival_date' => '2026-06-01'])
        ->assertFormFieldExists('unit_id', fn (Select $field): bool => $field->getOptions() === [$free->id => 'Free', $taken->id => 'Taken'])
        ->fillForm([...$state, 'adults' => 3])
        ->assertFormFieldExists('unit_id', fn (Select $field): bool => $field->getOptions() === [])
        ->fillForm([...$state, 'arrival_date' => '2026-06-05', 'departure_date' => '2026-06-03'])
        ->assertFormFieldExists('unit_id', fn (Select $field): bool => $field->getOptions() === []);

    expect($withdrawn->isWithdrawn())->toBeTrue();
});

it('refuses an occupied unit on create and creates nothing', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create();
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);
    Reservation::factory()->create(['unit_id' => $unit->id, 'arrival_date' => '2026-06-02', 'departure_date' => '2026-06-04']);

    livewire(CreateReservation::class)
        ->fillForm([
            'guest_id' => Guest::factory()->create()->id,
            'status' => 'confirmed',
            'room_type_id' => $roomType->id,
            'arrival_date' => '2026-06-03',
            'departure_date' => '2026-06-05',
            'adults' => 1,
            'children' => 0,
            'unit_id' => $unit->id,
            'nightly_rate' => '100',
        ])
        ->call('create')
        ->assertHasFormErrors(['unit_id']);

    expect(Reservation::query()->count())->toBe(1);
});

it('shows a clear validation error on the unit when another reservation wins the race on create', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create();
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $winner = Reservation::factory()->create(['unit_id' => $unit->id, 'arrival_date' => '2026-06-02', 'departure_date' => '2026-06-04']);

    // The form still offers the unit and the friendly pre-check misses the winner, as if it committed a moment later.
    app()->instance(AvailabilityService::class, staleAvailability());

    livewire(CreateReservation::class)
        ->fillForm([
            'guest_id' => Guest::factory()->create()->id,
            'status' => 'confirmed',
            'room_type_id' => $roomType->id,
            'arrival_date' => '2026-06-03',
            'departure_date' => '2026-06-05',
            'adults' => 1,
            'children' => 0,
            'unit_id' => $unit->id,
            'nightly_rate' => '100',
        ])
        ->call('create')
        ->assertHasFormErrors(['unit_id'])
        ->assertSee($winner->reference);

    expect(Reservation::query()->count())->toBe(1);
});

it('explains on the unit which reservation holds it when the unit was taken after the form was opened', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create();
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $winner = Reservation::factory()->create(['unit_id' => $unit->id, 'arrival_date' => '2026-06-02', 'departure_date' => '2026-06-04']);

    // The real availability: the unit is no longer among the free options, which must not turn into "The selected unit is invalid"
    livewire(CreateReservation::class)
        ->fillForm([
            'guest_id' => Guest::factory()->create()->id,
            'status' => 'confirmed',
            'room_type_id' => $roomType->id,
            'arrival_date' => '2026-06-03',
            'departure_date' => '2026-06-05',
            'adults' => 1,
            'children' => 0,
            'unit_id' => $unit->id,
            'nightly_rate' => '100',
        ])
        ->call('create')
        ->assertHasFormErrors(['unit_id'])
        ->assertSee($winner->reference)
        ->assertDontSee('The selected unit is invalid');

    expect(Reservation::query()->count())->toBe(1);
});

it('still refuses a unit of another room type on create', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create();
    $otherUnit = Unit::factory()->create();

    livewire(CreateReservation::class)
        ->fillForm([
            'guest_id' => Guest::factory()->create()->id,
            'status' => 'confirmed',
            'room_type_id' => $roomType->id,
            'arrival_date' => '2026-06-03',
            'departure_date' => '2026-06-05',
            'adults' => 1,
            'children' => 0,
            'unit_id' => $otherUnit->id,
            'nightly_rate' => '100',
        ])
        ->call('create')
        ->assertHasFormErrors(['unit_id']);

    expect(Reservation::query()->count())->toBe(0);
});

it('does not offer an empty choice for the status, which always has a value', function () {
    createTestProperty();

    livewire(CreateReservation::class)
        ->assertFormSet(['status' => 'confirmed'])
        ->assertFormFieldExists('status', fn (Select $field): bool => ! $field->canSelectPlaceholder());
});

it('validates required fields and the order of the dates on create', function () {
    createTestProperty();

    livewire(CreateReservation::class)
        ->fillForm([
            'guest_id' => null,
            'room_type_id' => null,
            'arrival_date' => '2026-06-05',
            'departure_date' => '2026-06-03',
            'unit_id' => null,
            'nightly_rate' => null,
        ])
        ->call('create')
        ->assertHasFormErrors([
            'guest_id' => 'required',
            'room_type_id' => 'required',
            'departure_date' => 'after',
            'unit_id' => 'required',
            'nightly_rate' => 'required',
        ]);
});

it('only offers pending and confirmed as the status of a new reservation', function () {
    createTestProperty();

    livewire(CreateReservation::class)
        ->assertFormSet(['status' => 'confirmed', 'adults' => 1, 'children' => 0])
        ->assertFormFieldExists('status', fn (Select $field): bool => array_keys($field->getOptions()) === ['pending', 'confirmed']);
});

it('prefills the nightly rate from the base price when the room type is chosen', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create(['base_price' => 150000]);

    livewire(CreateReservation::class)
        ->set('data.arrival_date', '2026-06-01')
        ->set('data.departure_date', '2026-06-04')
        ->set('data.room_type_id', $roomType->id)
        ->assertSet('data.nightly_rate', '1500.00')
        ->set('data.nightly_rate', '1300')
        ->assertSet('data.nightly_rate', '1300');
});

it('prefills the nightly rate from the base price before dates are chosen', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create(['base_price' => 90000]);

    livewire(CreateReservation::class)
        ->set('data.room_type_id', $roomType->id)
        ->assertSet('data.nightly_rate', '900.00');
});

it('clears the chosen unit when it no longer fits the dates', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create();
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);
    Reservation::factory()->create(['unit_id' => $unit->id, 'arrival_date' => '2026-06-10', 'departure_date' => '2026-06-12']);

    livewire(CreateReservation::class)
        ->set('data.room_type_id', $roomType->id)
        ->set('data.arrival_date', '2026-06-01')
        ->set('data.departure_date', '2026-06-03')
        ->set('data.unit_id', $unit->id)
        ->assertSet('data.unit_id', $unit->id)
        ->set('data.departure_date', '2026-06-11')
        ->assertSet('data.unit_id', null);
});

it('edits the dates, party size and nightly rate of a reservation', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create(['max_adults' => 2, 'max_occupancy' => 3]);
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $reservation = Reservation::factory()->create([
        'unit_id' => $unit->id,
        'arrival_date' => '2026-06-01',
        'departure_date' => '2026-06-03',
        'nightly_rate' => 100000,
    ]);

    livewire(EditReservation::class, ['record' => $reservation->getKey()])
        ->assertFormSet([
            'reference' => $reservation->reference,
            'room_type_id' => $roomType->id,
            'unit_id' => $unit->id,
            'nightly_rate' => '1000.00',
            'status' => 'confirmed',
        ])
        ->fillForm([
            'arrival_date' => '2026-06-02',
            'departure_date' => '2026-06-06',
            'adults' => 2,
            'children' => 1,
            'nightly_rate' => '1250.50',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $fresh = $reservation->fresh();

    expect($fresh->arrival_date->toDateString())->toBe('2026-06-02')
        ->and($fresh->departure_date->toDateString())->toBe('2026-06-06')
        ->and($fresh->adults)->toBe(2)
        ->and($fresh->children)->toBe(1)
        ->and($fresh->nightly_rate)->toBe(125050)
        ->and($fresh->reference)->toBe($reservation->reference)
        ->and(ReservationNight::query()->where('reservation_id', $reservation->id)->count())->toBe(4);
});

it('keeps the nightly rate unchanged when only the dates are edited', function () {
    createTestProperty();

    $unit = Unit::factory()->create();
    $reservation = Reservation::factory()->create([
        'unit_id' => $unit->id,
        'arrival_date' => '2026-06-01',
        'departure_date' => '2026-06-03',
        'nightly_rate' => 100000,
    ]);

    livewire(EditReservation::class, ['record' => $reservation->getKey()])
        ->fillForm(['departure_date' => '2026-06-04'])
        ->call('save')
        ->assertHasNoFormErrors();

    $fresh = $reservation->fresh();

    expect($fresh->nightly_rate)->toBe(100000)
        ->and($fresh->departure_date->toDateString())->toBe('2026-06-04');
});

it('moves a reservation to another free unit of the room type', function () {
    createTestProperty();

    $roomType = RoomType::factory()->create();
    $from = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $to = Unit::factory()->create(['room_type_id' => $roomType->id]);
    $reservation = Reservation::factory()->create(['unit_id' => $from->id]);

    livewire(EditReservation::class, ['record' => $reservation->getKey()])
        ->assertFormFieldExists('unit_id', fn (Select $field): bool => array_key_exists($from->id, $field->getOptions()) && array_key_exists($to->id, $field->getOptions()))
        ->fillForm(['unit_id' => $to->id])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($reservation->fresh()->unit_id)->toBe($to->id)
        ->and(ReservationNight::query()->where('unit_id', $from->id)->count())->toBe(0);
});

it('refuses an edit onto occupied nights with a validation error and changes nothing', function () {
    createTestProperty();

    $unit = Unit::factory()->create();
    Reservation::factory()->create(['unit_id' => $unit->id, 'arrival_date' => '2026-06-05', 'departure_date' => '2026-06-08']);
    $reservation = Reservation::factory()->create(['unit_id' => $unit->id, 'arrival_date' => '2026-06-01', 'departure_date' => '2026-06-03']);

    livewire(EditReservation::class, ['record' => $reservation->getKey()])
        ->fillForm(['departure_date' => '2026-06-06'])
        ->call('save')
        ->assertHasFormErrors(['unit_id']);

    expect($reservation->fresh()->departure_date->toDateString())->toBe('2026-06-03');
});

it('shows a clear validation error on the unit when another reservation wins the race on edit', function () {
    createTestProperty();

    $unit = Unit::factory()->create();
    $winner = Reservation::factory()->create(['unit_id' => $unit->id, 'arrival_date' => '2026-06-05', 'departure_date' => '2026-06-08']);
    $reservation = Reservation::factory()->create(['unit_id' => $unit->id, 'arrival_date' => '2026-06-01', 'departure_date' => '2026-06-03']);

    // The form still offers the unit and the friendly pre-check misses the winner, as if it committed a moment later.
    app()->instance(AvailabilityService::class, staleAvailability());

    livewire(EditReservation::class, ['record' => $reservation->getKey()])
        ->fillForm(['departure_date' => '2026-06-06'])
        ->call('save')
        ->assertHasFormErrors(['unit_id'])
        ->assertSee($winner->reference);

    expect($reservation->fresh()->departure_date->toDateString())->toBe('2026-06-03');
});

it('shows the winner at the unit when a create modal on another page loses the race', function () {
    createTestProperty();

    $unit = Unit::factory()->create();
    $winner = Reservation::factory()->create(['unit_id' => $unit->id, 'arrival_date' => '2026-06-02', 'departure_date' => '2026-06-04']);
    app()->instance(AvailabilityService::class, staleAvailability());

    livewire(ReservationModalsPage::class)
        ->mountAction('create')
        ->fillForm([
            'guest_id' => Guest::factory()->create()->id,
            'room_type_id' => $unit->room_type_id,
            'arrival_date' => '2026-06-03',
            'departure_date' => '2026-06-05',
            'unit_id' => $unit->id,
            'nightly_rate' => '100',
        ])
        ->callMountedAction()
        ->assertHasFormErrors(['unit_id'])
        ->assertMountedActionModalSee($winner->reference);

    expect(Reservation::query()->count())->toBe(1);
});

it('shows the winner at the unit when an edit modal on another page loses the race', function () {
    createTestProperty();

    $unit = Unit::factory()->create();
    $winner = Reservation::factory()->create(['unit_id' => $unit->id, 'arrival_date' => '2026-06-05', 'departure_date' => '2026-06-08']);
    $reservation = Reservation::factory()->create(['unit_id' => $unit->id, 'arrival_date' => '2026-06-01', 'departure_date' => '2026-06-03']);
    app()->instance(AvailabilityService::class, staleAvailability());

    livewire(ReservationModalsPage::class, ['reservationId' => $reservation->id])
        ->mountAction('edit')
        ->fillForm(['departure_date' => '2026-06-06'])
        ->callMountedAction()
        ->assertHasFormErrors(['unit_id'])
        ->assertMountedActionModalSee($winner->reference);

    expect($reservation->fresh()->departure_date->toDateString())->toBe('2026-06-03');
});

// Filament builds the operation of a modal from the names of all mounted actions, so it is not "create" in these
it('lets staff choose pending or confirmed in a create modal of any name', function (array $actions, ReservationStatus $status) {
    createTestProperty();

    $unit = Unit::factory()->create();
    $onFile = Reservation::factory()->create();

    livewire(ReservationModalsPage::class, ['reservationId' => $onFile->id])
        ->mountAction($actions)
        ->assertCount('mountedActions', count($actions))
        ->assertFormFieldIsHidden('reference')
        ->assertFormFieldEnabled('status')
        ->assertFormFieldExists('status', fn (Select $field): bool => array_keys($field->getOptions()) === ['pending', 'confirmed'])
        ->fillForm([
            'guest_id' => Guest::factory()->create()->id,
            'status' => $status->value,
            'room_type_id' => $unit->room_type_id,
            'arrival_date' => '2026-07-01',
            'departure_date' => '2026-07-04',
            'unit_id' => $unit->id,
            'nightly_rate' => '100',
        ])
        ->callMountedAction()
        ->assertHasNoErrors()
        // The submitted modal is closed, and only the one below it, if any, stays open
        ->assertCount('mountedActions', count($actions) - 1);

    expect(Reservation::query()->whereKeyNot($onFile->id)->sole()->status)->toBe($status);
})->with([
    'a name of its own' => [['book']],
    'nested in another action' => [['frontDesk', 'create']],
])->with([ReservationStatus::Pending, ReservationStatus::Confirmed]);

it('shows the reference and keeps the status read-only in an edit modal of any name', function () {
    createTestProperty();

    $reservation = Reservation::factory()->create();

    livewire(ReservationModalsPage::class, ['reservationId' => $reservation->id])
        ->mountAction('amend')
        ->assertFormFieldIsVisible('reference')
        ->assertSchemaStateSet(['reference' => $reservation->reference])
        ->assertFormFieldDisabled('status')
        ->assertFormFieldExists('status', fn (Select $field): bool => array_key_exists('cancelled', $field->getOptions()))
        ->fillForm(['status' => 'cancelled', 'departure_date' => $reservation->departure_date->addDay()->toDateString()])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and($reservation->fresh()->departure_date->toDateString())->toBe($reservation->departure_date->addDay()->toDateString());
});

it('does not let staff change the status or the reference from the edit form', function () {
    createTestProperty();

    $reservation = Reservation::factory()->create();

    livewire(EditReservation::class, ['record' => $reservation->getKey()])
        ->assertFormFieldDisabled('status')
        ->assertFormFieldDisabled('reference')
        ->fillForm(['status' => 'cancelled', 'reference' => 'ZZZZZZ'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Confirmed)
        ->and($reservation->fresh()->reference)->toBe($reservation->reference);
});

it('keeps a reservation on a withdrawn unit editable', function () {
    createTestProperty();

    $unit = Unit::factory()->create();
    $reservation = Reservation::factory()->create(['unit_id' => $unit->id]);
    $unit->withdraw();

    livewire(EditReservation::class, ['record' => $reservation->getKey()])
        ->fillForm(['nightly_rate' => '10'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($reservation->fresh()->nightly_rate)->toBe(1000);
});

it('shows the reservation with its total on the view page', function () {
    createTestProperty();

    $reservation = Reservation::factory()->create([
        'arrival_date' => '2026-06-01',
        'departure_date' => '2026-06-04',
        'nightly_rate' => 100000,
    ]);

    livewire(ViewReservation::class, ['record' => $reservation->getKey()])
        ->assertSee($reservation->reference)
        ->assertSee($reservation->guest->name)
        ->assertSee($reservation->unit->name)
        ->assertSee(ReservationResource::statusLabel(ReservationStatus::Confirmed))
        ->assertSee(Money::format(300000));
});

it('lists reference, guest, unit, dates, nights, status and total', function () {
    createTestProperty();

    $reservation = Reservation::factory()->create([
        'arrival_date' => '2026-06-01',
        'departure_date' => '2026-06-04',
        'nightly_rate' => 100000,
        'status' => ReservationStatus::Pending,
    ]);

    livewire(ListReservations::class)
        ->assertCanSeeTableRecords([$reservation])
        ->assertTableColumnStateSet('reference', $reservation->reference, $reservation)
        ->assertTableColumnStateSet('guest.name', $reservation->guest->name, $reservation)
        ->assertTableColumnStateSet('unit.name', $reservation->unit->name, $reservation)
        ->assertTableColumnStateSet('nights', 3, $reservation)
        ->assertTableColumnFormattedStateSet('status', ReservationResource::statusLabel(ReservationStatus::Pending), $reservation)
        ->assertTableColumnFormattedStateSet('total', Money::format(300000), $reservation)
        ->assertTableColumnExists('arrival_date')
        ->assertTableColumnExists('departure_date');
});

it('searches by reference, ignoring case, spaces and hyphens, and by guest name', function () {
    createTestProperty();

    $alice = Reservation::factory()->create([
        'reference' => 'BCD234',
        'guest_id' => Guest::factory()->create(['name' => 'Alice Wonder'])->id,
    ]);
    $bob = Reservation::factory()->create([
        'reference' => 'FGH567',
        'guest_id' => Guest::factory()->create(['name' => 'Bob Builder'])->id,
    ]);

    livewire(ListReservations::class)
        ->searchTable('bcd-234')
        ->assertCanSeeTableRecords([$alice])
        ->assertCanNotSeeTableRecords([$bob])
        ->searchTable('Builder')
        ->assertCanSeeTableRecords([$bob])
        ->assertCanNotSeeTableRecords([$alice]);
});

it('filters by status', function () {
    createTestProperty();

    $pending = Reservation::factory()->status(ReservationStatus::Pending)->create();
    $confirmed = Reservation::factory()->create();
    $cancelled = Reservation::factory()->status(ReservationStatus::Cancelled)->create();

    livewire(ListReservations::class)
        ->filterTable('status', ['pending', 'cancelled'])
        ->assertCanSeeTableRecords([$pending, $cancelled])
        ->assertCanNotSeeTableRecords([$confirmed]);
});

it('filters by the dates of the stay', function () {
    createTestProperty();

    $early = Reservation::factory()->create(['arrival_date' => '2026-06-01', 'departure_date' => '2026-06-03']);
    $middle = Reservation::factory()->create(['arrival_date' => '2026-06-08', 'departure_date' => '2026-06-12']);
    $late = Reservation::factory()->create(['arrival_date' => '2026-06-20', 'departure_date' => '2026-06-22']);

    livewire(ListReservations::class)
        ->filterTable('dates', ['from' => '2026-06-10', 'until' => '2026-06-20'])
        ->assertCanSeeTableRecords([$middle, $late])
        ->assertCanNotSeeTableRecords([$early])
        ->filterTable('dates', ['from' => '2026-06-03', 'until' => '2026-06-07'])
        ->assertCanNotSeeTableRecords([$early, $middle, $late])
        ->filterTable('dates', ['from' => '2026-06-02', 'until' => null])
        ->assertCanSeeTableRecords([$early, $middle, $late]);
});

it('has no delete action anywhere, whatever the host policy allows', function () {
    createTestProperty();

    Gate::policy(Reservation::class, AllowAllPolicy::class);

    $reservation = Reservation::factory()->create();

    expect(ReservationResource::canDelete($reservation))->toBeFalse()
        ->and(ReservationResource::canDeleteAny())->toBeFalse()
        ->and(ReservationResource::getDeleteAuthorizationResponse($reservation)->denied())->toBeTrue()
        ->and(ReservationResource::getDeleteAnyAuthorizationResponse()->denied())->toBeTrue();

    // What Filament's own delete actions ask, as a host that adds one would hit it.
    $page = livewire(ListReservations::class)->instance();

    expect($page->getDefaultActionAuthorizationResponse(DeleteAction::make()->record($reservation))?->denied())->toBeTrue()
        ->and($page->getDefaultActionAuthorizationResponse(DeleteBulkAction::make())?->denied())->toBeTrue();

    livewire(ListReservations::class)
        ->assertTableActionDoesNotExist('delete', record: $reservation)
        ->assertTableBulkActionDoesNotExist('delete');

    livewire(EditReservation::class, ['record' => $reservation->getKey()])
        ->assertActionDoesNotExist('delete');

    livewire(ViewReservation::class, ['record' => $reservation->getKey()])
        ->assertActionDoesNotExist('delete');
});

it('disables deleting a unit, a guest and a room type while a reservation refers to them, with an explanation', function () {
    createTestProperty();

    $reservation = Reservation::factory()->create();
    $unit = $reservation->unit;
    $guest = $reservation->guest;
    $roomType = $unit->roomType;

    livewire(ListUnits::class)
        ->assertTableActionDisabled('delete', $unit);

    livewire(EditUnit::class, ['record' => $unit->getKey()])
        ->assertActionDisabled('delete');

    livewire(ListGuests::class)
        ->assertTableActionDisabled('delete', $guest);

    livewire(EditGuest::class, ['record' => $guest->getKey()])
        ->assertActionDisabled('delete');

    livewire(ListRoomTypes::class)
        ->assertTableActionDisabled('delete', $roomType);

    livewire(EditRoomType::class, ['record' => $roomType->getKey()])
        ->assertActionDisabled('delete');

    expect(UnitResource::deleteAction()->record($unit)->getTooltip())->toBe(__('lodgekit::unit.notifications.cannot_delete_with_reservations'))
        ->and(GuestResource::deleteAction()->record($guest)->getTooltip())->toBe(__('lodgekit::guest.notifications.cannot_delete_with_reservations'))
        ->and(RoomTypeResource::deleteAction()->record($roomType)->getTooltip())->toBe(__('lodgekit::room_type.notifications.cannot_delete_with_reservations'));
});

it('still deletes a unit, a guest and a room type nothing refers to, and explains nothing', function () {
    createTestProperty();

    $unit = Unit::factory()->create();
    $guest = Guest::factory()->create();

    expect(UnitResource::deleteAction()->record($unit)->isDisabled())->toBeFalse()
        ->and(UnitResource::deleteAction()->record($unit)->getTooltip())->toBeNull()
        ->and(GuestResource::deleteAction()->record($guest)->isDisabled())->toBeFalse()
        ->and(GuestResource::deleteAction()->record($guest)->getTooltip())->toBeNull();
});

it('refuses to bulk delete units and guests that reservations refer to', function () {
    createTestProperty();

    $reservation = Reservation::factory()->create();

    livewire(ListUnits::class)
        ->callTableBulkAction('delete', [$reservation->unit])
        ->assertNotified(__('lodgekit::unit.notifications.cannot_delete_with_reservations'));

    livewire(ListGuests::class)
        ->callTableBulkAction('delete', [$reservation->guest])
        ->assertNotified(__('lodgekit::guest.notifications.cannot_delete_with_reservations'));

    livewire(ListRoomTypes::class)
        ->callTableBulkAction('delete', [$reservation->unit->roomType])
        ->assertNotified(__('lodgekit::room_type.notifications.cannot_delete_with_reservations'));

    expect(Unit::query()->count())->toBe(1)
        ->and(Guest::query()->count())->toBe(1)
        ->and(RoomType::query()->count())->toBe(1);
});

/**
 * An availability service whose answers are stale: the friendly pre-check sees no conflict and every unit of the
 * room type is offered, so only the unique index on the night rows (ADR-0003) can refuse the reservation.
 */
function staleAvailability(): AvailabilityService
{
    return new class extends AvailabilityService
    {
        public function findConflictingReservation($unit, $arrival, $departure, $ignore = null): ?Reservation
        {
            return null;
        }

        public function freeUnits($roomType, $arrival, $departure, int $adults, int $children = 0): Collection
        {
            $unitClass = ModelMap::resolve('unit');

            return $unitClass::query()->where('room_type_id', $roomType instanceof Model ? $roomType->getKey() : $roomType)->get();
        }
    };
}
