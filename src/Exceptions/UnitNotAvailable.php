<?php

declare(strict_types=1);

namespace Lodgekit\Exceptions;

use Illuminate\Validation\ValidationException;
use Lodgekit\Models\Reservation;

/**
 * Thrown when attempting to create or move a reservation onto an occupied unit (ADR-0003).
 */
class UnitNotAvailable extends ValidationException
{
    /**
     * @param  list<string>  $conflictingNights  Empty when it is no longer known which nights were taken
     */
    public static function forNights(?Reservation $conflictingReservation, array $conflictingNights = []): static
    {
        $key = match (true) {
            $conflictingReservation instanceof Reservation => 'unit_not_available_with_conflict',
            $conflictingNights !== [] => 'unit_not_available_on_nights',
            default => 'unit_not_available',
        };

        return static::withMessages([
            'unit_id' => (string) __('lodgekit::reservation.' . $key, [
                'reference' => $conflictingReservation?->reference,
                'nights' => implode(', ', $conflictingNights),
            ]),
        ]);
    }
}
