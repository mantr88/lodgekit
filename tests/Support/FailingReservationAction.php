<?php

declare(strict_types=1);

namespace Lodgekit\Tests\Support;

use Lodgekit\Models\ReservationAction;
use RuntimeException;

class FailingReservationAction extends ReservationAction
{
    protected static function booted(): void
    {
        parent::booted();

        static::creating(function (): void {
            throw new RuntimeException('history failed');
        });
    }
}
