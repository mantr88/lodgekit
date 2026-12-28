<?php

declare(strict_types=1);

namespace Lodgekit;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Lodgekit\Contracts\ReservationPricing;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\RoomType;

/**
 * The default pricing: nightly rate times nights, and for a quote the room type's base price times nights
 * (GLOSSARY.md). It stores nothing of its own, so an extension may subclass it and override only a part.
 */
class NightlyRatePricing implements ReservationPricing
{
    public function total(Reservation $reservation): int
    {
        return $reservation->nightly_rate * $reservation->nights;
    }

    public function load(Collection $reservations): void {}

    public function quote(RoomType $roomType, CarbonImmutable $arrival, CarbonImmutable $departure, ?int $adults = null, int $children = 0): int
    {
        return $roomType->base_price * (int) $arrival->diffInDays($departure);
    }

    public function reservationSaved(ReservationChange $change): void {}
}
