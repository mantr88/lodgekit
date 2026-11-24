<?php

declare(strict_types=1);

namespace Lodgekit\Tests\Support;

use Illuminate\Foundation\Auth\User;

class ReadOnlyReservationPolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user): bool
    {
        return true;
    }

    public function update(?User $user): bool
    {
        return false;
    }
}
