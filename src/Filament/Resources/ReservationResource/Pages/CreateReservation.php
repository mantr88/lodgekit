<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\ReservationResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Lodgekit\Filament\Resources\ReservationResource;
use Lodgekit\Lodgekit;

class CreateReservation extends CreateRecord
{
    protected static string $resource = ReservationResource::class;

    /**
     * Reservations are only ever created through the domain entry point, which holds the overbooking guard (ADR-0003).
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $staff = auth()->user();

        return ReservationResource::withFormErrors(
            fn (): Model => Lodgekit::createReservation($data, $staff instanceof Model ? $staff : null),
        );
    }
}
