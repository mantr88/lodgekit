<?php

use Carbon\CarbonImmutable;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Filament\Resources\ReservationResource;
use Lodgekit\Filament\Resources\ReservationResource\Pages\ListReservations;
use Lodgekit\Filament\Resources\ReservationResource\Pages\ViewReservation;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationAction;
use Lodgekit\Tests\Support\ReadOnlyReservationPolicy;
use Lodgekit\Tests\Support\TestUser;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');

    $this->staff = TestUser::create(['name' => 'John Staff', 'email' => 'john@example.test', 'password' => 'secret']);
    $this->actingAs($this->staff);

    createTestProperty();
    $this->travelTo(CarbonImmutable::parse('2026-06-10 09:00:00', 'Europe/Kyiv'));
});

function reservationIn(ReservationStatus $status, string $arrival = '2026-06-10', string $departure = '2026-06-13'): Reservation
{
    return Reservation::factory()->status($status)->create([
        'arrival_date' => $arrival,
        'departure_date' => $departure,
    ]);
}

it('shows on the reservation page only the actions the domain allows', function () {
    $reservation = reservationIn(ReservationStatus::Pending);

    livewire(ViewReservation::class, ['record' => $reservation->getRouteKey()])
        ->assertActionVisible('reservation_confirm')
        ->assertActionVisible('reservation_check_in')
        ->assertActionVisible('reservation_cancel')
        ->assertActionVisible('reservation_mark_no_show')
        ->assertActionHidden('reservation_check_out')
        ->assertActionHidden('reservation_reopen')
        ->assertActionHidden('reservation_undo_check_out');
});

it('hides the no-show action before the arrival date', function () {
    $reservation = reservationIn(ReservationStatus::Confirmed, '2026-06-11', '2026-06-13');

    livewire(ViewReservation::class, ['record' => $reservation->getRouteKey()])
        ->assertActionVisible('reservation_check_in')
        ->assertActionHidden('reservation_mark_no_show');
});

it('performs an action from the reservation page and records it with the staff member', function () {
    $reservation = reservationIn(ReservationStatus::Confirmed);

    livewire(ViewReservation::class, ['record' => $reservation->getRouteKey()])
        ->callAction('reservation_check_in')
        ->assertNotified();

    $entry = ReservationAction::query()->sole();

    expect($reservation->fresh()->status)->toBe(ReservationStatus::CheckedIn)
        ->and($entry->action)->toBe(ReservationActionType::CheckIn)
        ->and($entry->staff->is($this->staff))->toBeTrue();
});

it('shows the action history on the reservation page, in the property time zone', function () {
    $reservation = reservationIn(ReservationStatus::Confirmed);
    Lodgekit::performReservationAction($reservation, ReservationActionType::Cancel, $this->staff);
    Lodgekit::performReservationAction($reservation, ReservationActionType::Reopen);

    livewire(ViewReservation::class, ['record' => $reservation->getRouteKey()])
        ->assertSee(__('lodgekit::reservation.actions.cancel'))
        ->assertSee(__('lodgekit::reservation.actions.reopen'))
        ->assertSee('John Staff')
        ->assertSee(__('lodgekit::reservation.history.outside_panel'))
        ->assertSee('10 Jun 2026, 9:00 AM');
});

it('names the action history for screen readers in the panel language', function () {
    app()->setLocale('uk');
    $reservation = reservationIn(ReservationStatus::Confirmed);
    Lodgekit::performReservationAction($reservation, ReservationActionType::Cancel, $this->staff);

    livewire(ViewReservation::class, ['record' => $reservation->getRouteKey()])
        ->assertDontSee('Actions');
});

it('shows a deleted staff user as such in the action history', function () {
    $reservation = reservationIn(ReservationStatus::Confirmed);
    Lodgekit::performReservationAction($reservation, ReservationActionType::Cancel, $this->staff);
    $this->staff->delete();
    $this->actingAs(TestUser::make());

    livewire(ViewReservation::class, ['record' => $reservation->getRouteKey()])
        ->assertSee(__('lodgekit::reservation.history.deleted_user'));
});

it('tells staff when a reopen finds its nights taken', function () {
    $reservation = reservationIn(ReservationStatus::Cancelled);
    $reservation->unit->update(['name' => '<b>201</b>']);
    $conflict = Reservation::factory()->create([
        'unit_id' => $reservation->unit_id,
        'arrival_date' => '2026-06-11',
        'departure_date' => '2026-06-12',
    ]);

    livewire(ViewReservation::class, ['record' => $reservation->getRouteKey()])
        ->callAction('reservation_reopen')
        // A notification renders its title as HTML, so the name of a unit has to arrive escaped
        ->assertNotified(e(__('lodgekit::reservation.unit_not_available_with_conflict', [
            'the_unit' => "Unit <b>201</b> ({$reservation->unit->roomType->name})",
            'reference' => $conflict->reference,
            'nights' => '11 Jun 2026',
        ])));

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Cancelled);
});

it('shows the allowed actions on table rows only', function () {
    $pending = reservationIn(ReservationStatus::Pending);
    $checkedIn = reservationIn(ReservationStatus::CheckedIn);

    livewire(ListReservations::class)
        ->assertTableActionVisible('reservation_confirm', $pending)
        ->assertTableActionHidden('reservation_confirm', $checkedIn)
        ->assertTableActionVisible('reservation_check_out', $checkedIn)
        ->assertTableActionHidden('reservation_check_out', $pending);
});

it('performs an action from a table row', function () {
    $reservation = reservationIn(ReservationStatus::Pending);

    livewire(ListReservations::class)
        ->callTableAction('reservation_cancel', $reservation);

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Cancelled)
        ->and(ReservationAction::query()->sole()->staff->is($this->staff))->toBeTrue();
});

it('relies on the host policy: staff who cannot update a reservation cannot act on it', function () {
    Gate::policy(Reservation::class, ReadOnlyReservationPolicy::class);
    $reservation = reservationIn(ReservationStatus::Pending);

    livewire(ViewReservation::class, ['record' => $reservation->getRouteKey()])
        ->assertActionHidden('reservation_confirm');

    livewire(ListReservations::class)
        ->assertTableActionHidden('reservation_confirm', $reservation);
});

it('does not offer two "Cancel" buttons when it asks to confirm a cancellation', function (string $locale, string $action, ReservationStatus $status, string $heading, string $submit, string $dismiss) {
    app()->setLocale($locale);
    $reservation = reservationIn($status);

    if ($status === ReservationStatus::CheckedIn) {
        Lodgekit::performReservationAction($reservation, ReservationActionType::CheckOut, $this->staff);
    }

    $mounted = livewire(ViewReservation::class, ['record' => $reservation->getRouteKey()])
        ->mountAction($action)
        ->instance()
        ->getMountedAction();

    expect($mounted->getModalHeading())->toBe($heading)
        ->and($mounted->getModalSubmitActionLabel())->toBe($submit)
        ->and($mounted->getModalCancelActionLabel())->toBe($dismiss);
})->with([
    'cancel, en' => ['en', 'reservation_cancel', ReservationStatus::Confirmed, 'Cancel this reservation?', 'Cancel reservation', 'Go back'],
    'cancel, uk' => ['uk', 'reservation_cancel', ReservationStatus::Confirmed, 'Скасувати бронювання?', 'Скасувати бронювання', 'Назад'],
    'undo check-out, en' => ['en', 'reservation_undo_check_out', ReservationStatus::CheckedIn, 'Undo the check-out?', 'Undo check-out', 'Go back'],
    'undo check-out, uk' => ['uk', 'reservation_undo_check_out', ReservationStatus::CheckedIn, 'Скасувати виселення?', 'Скасувати виселення', 'Назад'],
]);

it('translates the actions in English and Ukrainian', function () {
    app()->setLocale('uk');

    foreach (ReservationActionType::cases() as $type) {
        expect(__('lodgekit::reservation.actions.' . $type->value))
            ->not->toBe('lodgekit::reservation.actions.' . $type->value)
            ->not->toBe(__('lodgekit::reservation.actions.' . $type->value, locale: 'en'));
    }

    expect(ReservationResource::reservationActions())->toHaveCount(count(ReservationActionType::cases()));
});

// A button the person still sees, for an action the domain no longer allows (another tab or another member of staff got there first)

it('explains on the reservation page that the reservation changed when a stale action is clicked', function () {
    $reservation = reservationIn(ReservationStatus::Confirmed);
    $page = livewire(ViewReservation::class, ['record' => $reservation->getRouteKey()]);

    Lodgekit::performReservationAction($reservation, ReservationActionType::Cancel, $this->staff);

    $page->call('mountAction', 'reservation_check_in')
        ->assertNotified(__('lodgekit::reservation.action_stale'))
        ->assertSee(__('lodgekit::reservation.status.cancelled'));

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Cancelled);
});

it('explains in the reservations table that the reservation changed when a stale action is clicked', function () {
    $reservation = reservationIn(ReservationStatus::Confirmed);
    $page = livewire(ListReservations::class);

    Lodgekit::performReservationAction($reservation, ReservationActionType::Cancel, $this->staff);

    $page->call('mountAction', 'reservation_check_in', [], ['table' => true, 'recordKey' => (string) $reservation->getKey()])
        ->assertNotified(__('lodgekit::reservation.action_stale'));

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Cancelled);
});

it('does not announce a stale reservation when the action opens normally', function () {
    $reservation = reservationIn(ReservationStatus::Confirmed);

    livewire(ViewReservation::class, ['record' => $reservation->getRouteKey()])
        ->call('mountAction', 'reservation_check_in')
        ->assertNotNotified(__('lodgekit::reservation.action_stale'))
        ->assertActionMounted('reservation_check_in');
});
