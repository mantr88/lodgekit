<?php

namespace Lodgekit\Tests\Support;

use Illuminate\Foundation\Auth\User;
use Lodgekit\Models\Guest;

class DenyGuestPolicy
{
    public function viewAny(?User $user): bool
    {
        return false;
    }

    public function create(?User $user): bool
    {
        return false;
    }

    public function update(?User $user, Guest $guest): bool
    {
        return false;
    }

    public function delete(?User $user, Guest $guest): bool
    {
        return false;
    }
}
