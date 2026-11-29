<?php

declare(strict_types=1);

namespace Lodgekit\Tests\Support;

use Illuminate\Foundation\Auth\User;

class DenyViewAnyReservationPolicy
{
    public function viewAny(?User $user): bool
    {
        return false;
    }
}
