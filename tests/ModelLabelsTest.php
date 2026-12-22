<?php

use Filament\Facades\Filament;
use Lodgekit\Filament\Resources\GuestResource;
use Lodgekit\Filament\Resources\GuestResource\Pages\CreateGuest;
use Lodgekit\Filament\Resources\GuestResource\Pages\ListGuests;
use Lodgekit\Filament\Resources\ReservationResource;
use Lodgekit\Filament\Resources\ReservationResource\Pages\CreateReservation;
use Lodgekit\Filament\Resources\ReservationResource\Pages\ListReservations;
use Lodgekit\Filament\Resources\RoomTypeResource;
use Lodgekit\Filament\Resources\RoomTypeResource\Pages\CreateRoomType;
use Lodgekit\Filament\Resources\RoomTypeResource\Pages\ListRoomTypes;
use Lodgekit\Filament\Resources\UnitResource;
use Lodgekit\Tests\Support\TestUser;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');
    $this->actingAs(TestUser::create(['name' => 'John Staff', 'email' => 'john@example.test', 'password' => 'secret']));
    createTestProperty();
});

// The button is compared with Filament's own translation: in 5.12.1 the Ukrainian one leaves the label out
it('writes model labels in lower case inside a phrase', function (string $locale, string $label, string $title) {
    app()->setLocale($locale);

    livewire(ListRoomTypes::class)->assertActionHasLabel('create', __('filament-actions::create.single.label', ['label' => $label]));

    expect(livewire(CreateRoomType::class)->instance()->getTitle())->toBe($title);
})->with([
    'en' => ['en', 'room type', 'Create room type'],
    'uk' => ['uk', 'тип номера', 'Створити тип номера'],
]);

it('writes the reservation label in lower case inside a Ukrainian phrase', function () {
    app()->setLocale('uk');

    livewire(ListReservations::class)->assertActionHasLabel('create', __('filament-actions::create.single.label', ['label' => 'бронювання']));

    expect(livewire(CreateReservation::class)->instance()->getTitle())->toBe('Створити бронювання');
});

it('declines the guest label after the verb', function (string $locale, string $button, string $title) {
    app()->setLocale($locale);

    livewire(ListGuests::class)->assertActionHasLabel('create', $button);

    expect(livewire(CreateGuest::class)->instance()->getTitle())->toBe($title);
})->with([
    'en' => ['en', 'New guest', 'Create guest'],
    'uk' => ['uk', 'Створити гостя', 'Створити гостя'],
]);

it('starts list titles and breadcrumbs with a capital, as in the navigation', function (string $locale) {
    app()->setLocale($locale);

    foreach ([GuestResource::class, ReservationResource::class, RoomTypeResource::class, UnitResource::class] as $resource) {
        expect($resource::getTitleCasePluralModelLabel())->toBe($resource::getNavigationLabel())
            ->and($resource::getBreadcrumb())->toBe($resource::getNavigationLabel());
    }
})->with(['en', 'uk']);
