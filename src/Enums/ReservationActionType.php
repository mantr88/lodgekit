<?php

declare(strict_types=1);

namespace Lodgekit\Enums;

/**
 * The kinds of reservation action (GLOSSARY.md): the only way a reservation's status changes.
 */
enum ReservationActionType: string
{
    case Confirm = 'confirm';
    case CheckIn = 'check_in';
    case CheckOut = 'check_out';
    case Cancel = 'cancel';
    case MarkNoShow = 'mark_no_show';
    case Reopen = 'reopen';
    case UndoCheckOut = 'undo_check_out';

    /**
     * @return list<ReservationStatus>
     */
    public function fromStatuses(): array
    {
        return match ($this) {
            self::Confirm => [ReservationStatus::Pending],
            self::CheckIn, self::Cancel, self::MarkNoShow => [ReservationStatus::Pending, ReservationStatus::Confirmed],
            self::CheckOut => [ReservationStatus::CheckedIn],
            self::Reopen => [ReservationStatus::Cancelled, ReservationStatus::NoShow],
            self::UndoCheckOut => [ReservationStatus::CheckedOut],
        };
    }

    public function toStatus(): ReservationStatus
    {
        return match ($this) {
            self::Confirm, self::Reopen => ReservationStatus::Confirmed,
            self::CheckIn, self::UndoCheckOut => ReservationStatus::CheckedIn,
            self::CheckOut => ReservationStatus::CheckedOut,
            self::Cancel => ReservationStatus::Cancelled,
            self::MarkNoShow => ReservationStatus::NoShow,
        };
    }
}
