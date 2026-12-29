<?php

namespace Lodgekit\Tests\Support;

use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Pages\Page;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Lodgekit\Filament\Resources\ReservationResource;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Reservation;

/**
 * A page of another package, or of the host, that opens the reservation form and view in modals.
 */
class ReservationModalsPage extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    public ?int $reservationId = null;

    protected function getHeaderActions(): array
    {
        return [
            $this->createReservationAction(),
            $this->createReservationAction('book'),
            $this->editReservationAction(),
            $this->editReservationAction('amend'),
            ViewAction::make()
                ->record(fn (): ?Reservation => $this->reservation())
                ->schema(fn (Schema $schema): Schema => ReservationResource::infolist($schema)),
            // A create action opened from the modal of another action, here one about a reservation
            Action::make('frontDesk')
                ->record(fn (): ?Reservation => $this->reservation())
                ->requiresConfirmation()
                ->registerModalActions([$this->createReservationAction()]),
        ];
    }

    private function createReservationAction(?string $name = null): CreateAction
    {
        return CreateAction::make($name)
            ->model(ReservationResource::getModel())
            ->schema(fn (Schema $schema): Schema => ReservationResource::form($schema))
            ->using(fn (Action $action, array $data): Model => ReservationResource::withFormErrors(
                fn (): Model => Lodgekit::createReservation($data),
                "mountedActions.{$action->getNestingIndex()}.data",
            ));
    }

    private function editReservationAction(?string $name = null): EditAction
    {
        return EditAction::make($name)
            ->record(fn (): ?Reservation => $this->reservation())
            ->schema(fn (Schema $schema): Schema => ReservationResource::form($schema))
            ->using(fn (Action $action, Reservation $record, array $data): Model => ReservationResource::withFormErrors(
                fn (): Model => Lodgekit::updateReservation($record, $data),
                "mountedActions.{$action->getNestingIndex()}.data",
            ));
    }

    private function reservation(): ?Reservation
    {
        return $this->reservationId === null ? null : Reservation::query()->find($this->reservationId);
    }
}
