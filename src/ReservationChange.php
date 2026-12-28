<?php

declare(strict_types=1);

namespace Lodgekit;

use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Models\Reservation;

/**
 * Public PHP API: one write of a reservation, as the pricing contract sees it.
 *
 * A creation has no state before. An edit and a reservation action have one, and only an action names itself,
 * so an early check-out (the action CheckOut, with an earlier departure date after than before) is told from
 * a date edit, and Undo check-out from every other action.
 */
final readonly class ReservationChange
{
    /**
     * @param  Reservation  $after  The reservation as stored by this write.
     * @param  Reservation|null  $before  A copy of the reservation as it was stored before; never save it.
     * @param  array<string, mixed>  $attributes  What the caller passed to create or edit the reservation,
     *                                            including keys Lodgekit does not know; empty for an action.
     */
    public function __construct(
        public Reservation $after,
        public ?Reservation $before = null,
        public ?ReservationActionType $action = null,
        public array $attributes = [],
    ) {}

    public function isCreation(): bool
    {
        return ! $this->before instanceof Reservation;
    }

    public function isEdit(): bool
    {
        return $this->before instanceof Reservation && ! $this->action instanceof ReservationActionType;
    }
}
