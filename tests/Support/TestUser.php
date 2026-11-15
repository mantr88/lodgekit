<?php

namespace Lodgekit\Tests\Support;

use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Foundation\Auth\User;

class TestUser extends User implements FilamentUser
{
    protected $table = 'users';

    protected $guarded = [];

    public static function make(): static
    {
        return (new static)->forceFill([
            'id' => 1,
            'name' => 'Test staff',
            'email' => 'staff@example.test',
            'password' => 'secret',
        ]);
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return true;
    }
}
