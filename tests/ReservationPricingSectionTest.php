<?php

use Filament\Facades\Filament;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Component;
use Illuminate\Validation\ValidationException;
use Lodgekit\Contracts\ReservationPricingSection;
use Lodgekit\Filament\NightlyRatePricingSection;
use Lodgekit\Filament\Resources\ReservationResource\Pages\CreateReservation;
use Lodgekit\Filament\Resources\ReservationResource\Pages\EditReservation;
use Lodgekit\Filament\Resources\ReservationResource\Pages\ViewReservation;
use Lodgekit\LodgekitServiceProvider;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;
use Lodgekit\Support\Money;
use Lodgekit\Tests\Support\FakeExtensionPricing;
use Lodgekit\Tests\Support\FakeExtensionPricingSection;
use Lodgekit\Tests\Support\ReservationModalsPage;
use Lodgekit\Tests\Support\TestUser;

use function Pest\Livewire\livewire;

beforeEach(function () {
    createTestProperty();
    Filament::setCurrentPanel('admin');

    $this->actingAs(TestUser::make());
});

it('puts the pricing section of an extension into the form in place of its own', function () {
    FakeExtensionPricingSection::install();

    livewire(CreateReservation::class)
        ->assertFormFieldExists('promo_code')
        ->assertFormFieldDoesNotExist('nightly_rate');
});

it('lets the section react to the room type, unit, dates and party size', function () {
    FakeExtensionPricingSection::install();
    $unit = Unit::factory()->create();

    livewire(CreateReservation::class)
        ->set('data.room_type_id', $unit->room_type_id)
        ->set('data.arrival_date', '2026-06-01')
        ->set('data.departure_date', '2026-06-04')
        ->set('data.adults', 2)
        ->set('data.children', 1)
        ->set('data.unit_id', $unit->id)
        ->assertSee("Pricing room type [{$unit->room_type_id}], unit [{$unit->id}], 2026-06-01 to 2026-06-04, party 2+1")
        // A test renders after every change; a browser only sends a choice of a live field to the server
        ->assertFormFieldExists('unit_id', checkFieldUsing: fn (Select $field): bool => $field->isLive());
});

it('hands the fields of the section to the pricing contract on create', function () {
    FakeExtensionPricingSection::install();
    $pricing = FakeExtensionPricing::install();
    $unit = Unit::factory()->create();

    livewire(CreateReservation::class)
        ->fillForm([
            'guest_id' => Guest::factory()->create()->id,
            'room_type_id' => $unit->room_type_id,
            'arrival_date' => '2026-06-01',
            'departure_date' => '2026-06-04',
            'unit_id' => $unit->id,
            'promo_code' => 'SPRING',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect($pricing->changes)->toHaveCount(1)
        ->and($pricing->changes[0]->attributes['promo_code'])->toBe('SPRING');
});

it('books at the base price when the replaced section has no nightly rate', function () {
    FakeExtensionPricingSection::install();
    $roomType = RoomType::factory()->create(['base_price' => 123400]);
    $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);

    livewire(CreateReservation::class)
        ->fillForm(['guest_id' => Guest::factory()->create()->id])
        // Choosing the room type is what makes the form write a nightly rate
        ->set('data.room_type_id', $roomType->id)
        ->fillForm([
            'arrival_date' => '2026-06-01',
            'departure_date' => '2026-06-04',
            'unit_id' => $unit->id,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Reservation::query()->sole()->nightly_rate)->toBe(123400);
});

it('fills the fields of the section on edit and hands them to the pricing contract', function () {
    FakeExtensionPricingSection::install();
    $pricing = FakeExtensionPricing::install();
    $reservation = Reservation::factory()->create(['nightly_rate' => 100000]);

    livewire(EditReservation::class, ['record' => $reservation->id])
        ->assertSchemaStateSet(['promo_code' => 'STORED-' . $reservation->id])
        ->fillForm(['promo_code' => 'SUMMER'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($pricing->changes)->toHaveCount(1)
        ->and($pricing->changes[0]->attributes['promo_code'])->toBe('SUMMER')
        ->and($reservation->fresh()?->nightly_rate)->toBe(100000);
});

it('lets the section ask staff to decide something before an edit is saved', function () {
    FakeExtensionPricingSection::install();
    $pricing = FakeExtensionPricing::install();
    $reservation = Reservation::factory()->create(['arrival_date' => '2026-06-01', 'departure_date' => '2026-06-04']);

    $edit = livewire(EditReservation::class, ['record' => $reservation->id])
        ->assertFormFieldIsHidden('price_decision')
        ->fillForm(['departure_date' => '2026-06-06'])
        ->assertFormFieldIsVisible('price_decision')
        ->call('save')
        ->assertHasFormErrors(['price_decision' => 'required']);

    expect($pricing->changes)->toBe([])
        ->and($reservation->fresh()?->departure_date->toDateString())->toBe('2026-06-04');

    $edit->fillForm(['price_decision' => 'reprice'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($pricing->changes[0]->attributes['price_decision'])->toBe('reprice')
        ->and($reservation->fresh()?->departure_date->toDateString())->toBe('2026-06-06');
});

it('works in a create modal on another page', function () {
    FakeExtensionPricingSection::install();
    $pricing = FakeExtensionPricing::install();
    $unit = Unit::factory()->create();

    livewire(ReservationModalsPage::class)
        ->mountAction('create')
        ->fillForm([
            'guest_id' => Guest::factory()->create()->id,
            'room_type_id' => $unit->room_type_id,
            'arrival_date' => '2026-06-01',
            'departure_date' => '2026-06-04',
            'unit_id' => $unit->id,
            'promo_code' => 'SPRING',
        ])
        ->assertMountedActionModalSee("Pricing room type [{$unit->room_type_id}], unit [{$unit->id}], 2026-06-01 to 2026-06-04, party 1+0")
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($pricing->changes)->toHaveCount(1)
        ->and($pricing->changes[0]->attributes['promo_code'])->toBe('SPRING');
});

it('works in an edit modal on another page', function () {
    FakeExtensionPricingSection::install();
    $pricing = FakeExtensionPricing::install();
    $reservation = Reservation::factory()->create(['arrival_date' => '2026-06-01', 'departure_date' => '2026-06-04']);
    $roomTypeId = $reservation->unit->room_type_id;

    livewire(ReservationModalsPage::class, ['reservationId' => $reservation->id])
        ->mountAction('edit')
        ->assertMountedActionModalSee("Pricing room type [{$roomTypeId}], unit [{$reservation->unit_id}]")
        ->fillForm(['departure_date' => '2026-06-06', 'promo_code' => 'SUMMER', 'price_decision' => 'keep'])
        ->callMountedAction()
        ->assertHasNoFormErrors();

    expect($pricing->changes)->toHaveCount(1)
        ->and($pricing->changes[0]->attributes['promo_code'])->toBe('SUMMER')
        ->and($pricing->changes[0]->attributes['price_decision'])->toBe('keep')
        ->and($reservation->fresh()?->departure_date->toDateString())->toBe('2026-06-06');
});

it('shows the refusal of an extension at its field in a create modal on another page', function () {
    FakeExtensionPricingSection::install();
    $pricing = FakeExtensionPricing::install();
    $pricing->afterSaving = fn () => throw ValidationException::withMessages(['promo_code' => 'This code has expired.']);
    $unit = Unit::factory()->create();

    livewire(ReservationModalsPage::class)
        ->mountAction('create')
        ->fillForm([
            'guest_id' => Guest::factory()->create()->id,
            'room_type_id' => $unit->room_type_id,
            'arrival_date' => '2026-06-01',
            'departure_date' => '2026-06-04',
            'unit_id' => $unit->id,
            'promo_code' => 'SPRING',
        ])
        ->callMountedAction()
        ->assertHasFormErrors(['promo_code'])
        ->assertMountedActionModalSee('This code has expired.');

    expect(Reservation::query()->count())->toBe(0);
});

it('shows the section of the extension in a view modal on another page', function () {
    FakeExtensionPricingSection::install();
    $reservation = Reservation::factory()->create();

    livewire(ReservationModalsPage::class, ['reservationId' => $reservation->id])
        ->mountAction('view')
        ->assertMountedActionModalSee('Breakdown of ' . $reservation->reference);
});

it('lets an extension replace the section of the view alone', function () {
    app()->singleton(ReservationPricingSection::class, fn (): ReservationPricingSection => new class extends NightlyRatePricingSection
    {
        public function infolist(): Component
        {
            return (new FakeExtensionPricingSection)->infolist();
        }
    });
    $reservation = Reservation::factory()->create();

    livewire(ViewReservation::class, ['record' => $reservation->id])
        ->assertSee('Breakdown of ' . $reservation->reference);
    livewire(EditReservation::class, ['record' => $reservation->id])
        ->assertFormFieldExists('nightly_rate');
});

it('lets an extension replace the section of the form alone', function () {
    app()->singleton(ReservationPricingSection::class, fn (): ReservationPricingSection => new class extends NightlyRatePricingSection
    {
        public function form(): Component
        {
            return (new FakeExtensionPricingSection)->form();
        }
    });
    $reservation = Reservation::factory()->create(['nightly_rate' => 100000]);

    livewire(CreateReservation::class)->assertFormFieldExists('promo_code');
    livewire(ViewReservation::class, ['record' => $reservation->id])
        ->assertSee(Money::format(100000));
});

it('keeps the section of an extension that registered before Lodgekit', function () {
    FakeExtensionPricingSection::install();

    app()->getProvider(LodgekitServiceProvider::class)->packageRegistered();

    expect(app(ReservationPricingSection::class))->toBeInstanceOf(FakeExtensionPricingSection::class);
});

it('puts the pricing section of an extension into the view in place of its own', function () {
    FakeExtensionPricingSection::install();
    $reservation = Reservation::factory()->create();

    livewire(ViewReservation::class, ['record' => $reservation->id])
        ->assertSee('Breakdown of ' . $reservation->reference)
        ->assertDontSee(__('lodgekit::reservation.fields.nightly_rate'));
});
