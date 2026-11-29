<?php

declare(strict_types=1);

namespace Lodgekit\Tests\Support;

use Illuminate\Foundation\Auth\User;

/**
 * A host policy that permits every operation, to prove the plugin's own rules hold against it.
 */
class AllowAllPolicy
{
    public function viewAny(?User $user): bool
    {
        return true;
    }

    public function view(?User $user): bool
    {
        return true;
    }

    public function create(?User $user): bool
    {
        return true;
    }

    public function update(?User $user): bool
    {
        return true;
    }

    public function delete(?User $user): bool
    {
        return true;
    }

    public function deleteAny(?User $user): bool
    {
        return true;
    }
}
