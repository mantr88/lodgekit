<?php

namespace Lodgekit\Tests\Support;

use Illuminate\Foundation\Auth\User;

class DenyUpdatePolicy
{
    public function update(?User $user): bool
    {
        return false;
    }
}
