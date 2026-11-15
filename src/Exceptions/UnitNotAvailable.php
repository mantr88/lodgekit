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
     * @param  list<string>  $conflictingNights
     */
    public static function forNights(?Reservation $conflictingReservation, array $conflictingNights = []): static
    {
        $message = $conflictingReservation instanceof Reservation
            ? (string) __('lodgekit::reservation.unit_not_available_with_conflict', [
                'reference' => $conflictingReservation->reference,
                'nights' => implode(', ', $conflictingNights),
            ])
            : (string) __('lodgekit::reservation.unit_not_available');

        return static::withMessages([
            'unit_id' => $message,
        ]);
    }
}
