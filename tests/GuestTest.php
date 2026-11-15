<?php

use Illuminate\Database\QueryException;
use Lodgekit\ModelMap;
use Lodgekit\Models\Guest;
use Lodgekit\Tests\Support\CustomGuest;

it('stores a required name and optional email, phone and notes', function () {
    $guest = Guest::create([
        'name' => 'Alice Smith',
        'email' => 'alice@example.com',
        'phone' => '+380501234567',
        'notes' => 'Prefers a quiet room.',
    ]);

    expect($guest->fresh())
        ->name->toBe('Alice Smith')
        ->email->toBe('alice@example.com')
        ->phone->toBe('+380501234567')
        ->notes->toBe('Prefers a quiet room.');
});

it('allows optional fields to be null', function () {
    $guest = Guest::create([
        'name' => 'Bob Jones',
    ]);

    expect($guest->fresh())
        ->name->toBe('Bob Jones')
        ->email->toBeNull()
        ->phone->toBeNull()
        ->notes->toBeNull();
});

it('requires a name at the database level', function () {
    Guest::create([
        'name' => null,
    ]);
})->throws(QueryException::class);

it('does not enforce uniqueness on name, email, phone or notes', function () {
    $attributes = [
        'name' => 'John Doe',
        'email' => 'john@example.com',
        'phone' => '+380509999999',
        'notes' => 'Same details',
    ];

    $first = Guest::create($attributes);
    $second = Guest::create($attributes);

    expect(Guest::query()->count())->toBe(2)
        ->and($first->id)->not->toBe($second->id)
        ->and($first->email)->toBe($second->email);
});

it('has a factory that creates valid guests', function () {
    $guest = Guest::factory()->create();

    expect($guest)->toBeInstanceOf(Guest::class)
        ->and($guest->name)->toBeString()->not->toBeEmpty();
});

it('creates the replacement model through the factory when one is configured', function () {
    config()->set('lodgekit.models.guest', CustomGuest::class);

    $guest = Guest::factory()->create();

    expect($guest)->toBeInstanceOf(CustomGuest::class)
        ->and(ModelMap::resolve('guest'))->toBe(CustomGuest::class);
});
