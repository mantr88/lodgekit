<?php

declare(strict_types=1);

namespace Lodgekit\Enums;

/**
 * The status of a reservation (GLOSSARY.md).
 */
enum ReservationStatus: string
{
    case Pending = 'pending';
    case Confirmed = 'confirmed';
    case CheckedIn = 'checked_in';
    case CheckedOut = 'checked_out';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    /**
     * Whether reservations in this status occupy nights in reservation_nights (ADR-0003).
     */
    public function occupiesNights(): bool
    {
        return match ($this) {
            self::Pending, self::Confirmed, self::CheckedIn, self::CheckedOut => true,
            self::Cancelled, self::NoShow => false,
        };
    }
}
