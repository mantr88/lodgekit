<?php

declare(strict_types=1);

namespace Lodgekit\Exceptions;

use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Models\Reservation;
use RuntimeException;

/**
 * Thrown when a reservation action is attempted on a reservation that does not allow it (GLOSSARY.md).
 */
final class ReservationActionNotAllowed extends RuntimeException
{
    public static function for(Reservation $reservation, ReservationActionType $action): self
    {
        return new self((string) __('lodgekit::reservation.action_not_allowed', [
            'action' => (string) __('lodgekit::reservation.actions.' . $action->value),
            'status' => (string) __('lodgekit::reservation.status.' . $reservation->status->value),
        ]));
    }
}
