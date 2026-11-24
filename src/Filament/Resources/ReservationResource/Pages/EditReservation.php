<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\ReservationResource\Pages;

use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Lodgekit\Filament\Resources\ReservationResource;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Reservation;

class EditReservation extends EditRecord
{
    protected static string $resource = ReservationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }

    /**
     * The room type is derived from the unit, so it is only a helper for choosing a unit.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        /** @var Reservation $reservation */
        $reservation = $this->getRecord();

        $data['room_type_id'] = $reservation->unit->room_type_id;

        return $data;
    }

    /**
     * Edits go through the same guard as creation (ADR-0003).
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        /** @var Reservation $record */
        return ReservationResource::withFormErrors(
            fn (): Model => Lodgekit::updateReservation($record, $data),
        );
    }
}
