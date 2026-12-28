<?php

declare(strict_types=1);

namespace Lodgekit\Contracts;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\RoomType;
use Lodgekit\ReservationChange;

/**
 * Public PHP API: what the nights of a reservation cost. An extension binds its own implementation in the
 * container; without one, NightlyRatePricing is bound (ADR-0015).
 *
 * Amounts are integers in the minor unit of the property's currency (ADR-0004).
 */
interface ReservationPricing
{
    /**
     * The total of the reservation's nights. It must answer for any reservation, whether or not load() was
     * called with it, including one that was never passed to reservationSaved(), such as one created before
     * the extension was installed.
     */
    public function total(Reservation $reservation): int;

    /**
     * Called with the reservations whose totals are about to be shown together. An implementation that reads
     * data of its own reads it here for all of them at once, so that total() does not query once per row.
     * What it keeps must be dropped in reservationSaved(), and must not outlive the request: bind the
     * implementation with scoped(), not singleton(), so that Octane and queue workers give each request and job
     * a fresh one.
     *
     * @param  Collection<int, Reservation>  $reservations
     */
    public function load(Collection $reservations): void;

    /**
     * The price of a stay that is not booked. The departure date is after the arrival date; the party size is
     * passed as the caller gave it, unchecked against the room type's limits.
     */
    public function quote(RoomType $roomType, CarbonImmutable $arrival, CarbonImmutable $departure, ?int $adults = null, int $children = 0): int;

    /**
     * Called after a reservation is created or edited and after every reservation action, inside the same
     * database transaction. Whatever it throws rolls the whole write back. The transaction is retried on a
     * deadlock, so it may run again for one write: keep side effects outside the database for after commit.
     */
    public function reservationSaved(ReservationChange $change): void;
}
