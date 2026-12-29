<?php

declare(strict_types=1);

namespace Lodgekit\Exceptions;

use Illuminate\Validation\ValidationException;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\Unit;
use Lodgekit\Support\Dates;

/**
 * Thrown when attempting to create or move a reservation onto an occupied unit (ADR-0003).
 */
class UnitNotAvailable extends ValidationException
{
    /**
     * @param  list<string>  $conflictingNights  Empty when it is no longer known which nights were taken
     * @param  Unit|null  $unit  Named in the message together with its room type, when given
     */
    public static function forNights(?Reservation $conflictingReservation, array $conflictingNights = [], ?Unit $unit = null): static
    {
        $key = match (true) {
            $conflictingReservation instanceof Reservation => 'unit_not_available_with_conflict',
            $conflictingNights !== [] => 'unit_not_available_on_nights',
            default => 'unit_not_available',
        };

        $theUnit = $unit instanceof Unit
            ? __('lodgekit::reservation.named_unit', ['unit' => $unit->name, 'room_type' => $unit->roomType->name])
            : __('lodgekit::reservation.the_unit');

        return static::withMessages([
            'unit_id' => (string) __('lodgekit::reservation.' . $key, [
                'the_unit' => $theUnit,
                'reference' => $conflictingReservation?->reference,
                'nights' => Dates::nights($conflictingNights),
            ]),
        ]);
    }
}
