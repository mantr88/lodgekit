<?php

use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Filament\Support\Facades\FilamentTimezone;
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Exceptions\UnitNotAvailable;
use Lodgekit\Filament\Resources\GuestResource\Pages\ViewGuest;
use Lodgekit\Filament\Resources\ReservationResource;
use Lodgekit\Filament\Resources\ReservationResource\Pages\ViewReservation;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Reservation;
use Lodgekit\Tests\Support\TestUser;

use function Pest\Livewire\livewire;

it('writes a date with the month as a word, in the language of the app', function (string $locale, string $expected) {
    app()->setLocale($locale);

    expect(ReservationResource::formatDate(CarbonImmutable::parse('2027-01-05')))->toBe($expected);
})->with([
    'en' => ['en', '5 Jan 2027'],
    'uk' => ['uk', '5 січ 2027'],
]);

it('writes the times of check-in, check-out and the action history the same way', function (string $locale, string $checkedIn, string $checkedOut) {
    Filament::setCurrentPanel('admin');
    $this->actingAs(TestUser::make());
    createTestProperty();
    app()->setLocale($locale);

    $this->travelTo(CarbonImmutable::parse('2027-01-05 14:30', 'Europe/Kyiv'));
    $reservation = Reservation::factory()->create(['arrival_date' => '2027-01-05', 'departure_date' => '2027-01-07']);
    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckIn);

    $this->travelTo(CarbonImmutable::parse('2027-01-07 11:15', 'Europe/Kyiv'));
    Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut);

    // Each time shows twice: at the top of the page and in the action history
    $page = livewire(ViewReservation::class, ['record' => $reservation->getRouteKey()]);

    expect(substr_count($page->html(), $checkedIn))->toBe(2)
        ->and(substr_count($page->html(), $checkedOut))->toBe(2);
})->with([
    'en' => ['en', '5 Jan 2027, 2:30 PM', '7 Jan 2027, 11:15 AM'],
    'uk' => ['uk', '5 січ 2027, 14:30', '7 січ 2027, 11:15'],
]);

it('writes when a guest was anonymised the same way, in the time zone the panel shows times in', function (string $locale, string $expected) {
    Filament::setCurrentPanel('admin');
    $this->actingAs(TestUser::make());
    createTestProperty();
    app()->setLocale($locale);
    FilamentTimezone::set('Europe/Kyiv');

    $this->travelTo(CarbonImmutable::parse('2027-01-05 12:30', 'UTC'));
    $guest = Guest::factory()->create();
    $guest->anonymise();

    livewire(ViewGuest::class, ['record' => $guest->getKey()])
        ->assertSee($expected);
})->with([
    'en' => ['en', '5 Jan 2027, 2:30 PM'],
    'uk' => ['uk', '5 січ 2027, 14:30'],
]);

it('writes the nights of a refusal with the month as a word, nights in a row as one range', function (string $locale, array $nights, string $expected) {
    app()->setLocale($locale);

    expect(UnitNotAvailable::forNights(null, $nights)->errors()['unit_id'][0])
        ->toBe(__('lodgekit::reservation.unit_not_available_on_nights', ['the_unit' => __('lodgekit::reservation.the_unit'), 'nights' => $expected]));
})->with([
    'one night, en' => ['en', ['2027-01-05'], '5 Jan 2027'],
    'one night, uk' => ['uk', ['2027-01-05'], '5 січ 2027'],
    'two nights, en' => ['en', ['2027-01-05', '2027-01-06'], '5 Jan 2027 – 6 Jan 2027'],
    'a run, en' => ['en', ['2027-01-05', '2027-01-06', '2027-01-07'], '5 Jan 2027 – 7 Jan 2027'],
    'a run, uk' => ['uk', ['2027-01-05', '2027-01-06', '2027-01-07'], '5 січ 2027 – 7 січ 2027'],
    'two runs, en' => ['en', ['2027-01-05', '2027-01-06', '2027-01-09', '2027-01-10'], '5 Jan 2027 – 6 Jan 2027, 9 Jan 2027 – 10 Jan 2027'],
    'two runs, uk' => ['uk', ['2027-01-05', '2027-01-06', '2027-01-09', '2027-01-10'], '5 січ 2027 – 6 січ 2027, 9 січ 2027 – 10 січ 2027'],
    'separate nights, en' => ['en', ['2027-01-05', '2027-01-07'], '5 Jan 2027, 7 Jan 2027'],
    'over the end of a month, en' => ['en', ['2027-01-30', '2027-01-31', '2027-02-01'], '30 Jan 2027 – 1 Feb 2027'],
    'over the end of a month, uk' => ['uk', ['2027-01-30', '2027-01-31', '2027-02-01'], '30 січ 2027 – 1 лют 2027'],
]);
