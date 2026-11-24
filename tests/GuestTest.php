<?php

use Illuminate\Database\QueryException;
use Lodgekit\ModelMap;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Reservation;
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

it('anonymises a guest irreversibly while keeping their reservations', function () {
    $guest = Guest::factory()->create([
        'name' => 'Alice Smith',
        'email' => 'alice@example.com',
        'phone' => '+380501234567',
        'notes' => 'Prefers a quiet room.',
    ]);
    $reservation = Reservation::factory()->create(['guest_id' => $guest->id]);

    expect($guest->isAnonymised())->toBeFalse();

    $guest->anonymise();

    $fresh = $guest->fresh();

    expect($fresh->isAnonymised())->toBeTrue()
        ->and($fresh->anonymised_at)->not->toBeNull()
        ->and($fresh->getRawOriginal('name'))->not->toContain('Alice')
        ->and($fresh->email)->toBeNull()
        ->and($fresh->phone)->toBeNull()
        ->and($fresh->notes)->toBeNull()
        ->and($fresh->reservations()->pluck('id')->all())->toBe([$reservation->id])
        ->and($reservation->fresh()->guest->is($fresh))->toBeTrue();
});

it('shows every anonymised guest under one fixed placeholder name in the current language', function () {
    $first = Guest::factory()->create(['name' => 'Alice Smith']);
    $second = Guest::factory()->create(['name' => 'Bob Jones']);

    $first->anonymise();
    $second->anonymise();

    app()->setLocale('en');
    expect($first->fresh()->name)->toBe('Anonymised guest')
        ->and($second->fresh()->name)->toBe('Anonymised guest');

    app()->setLocale('uk');
    expect($first->fresh()->name)->toBe('Анонімізований гість');
});

it('refuses to turn an anonymised guest back into a real person', function () {
    $guest = Guest::factory()->create();
    $guest->anonymise();

    $guest->fresh()->update(['name' => 'Alice Smith', 'email' => 'alice@example.com']);
})->throws(LogicException::class);

it('leaves an already anonymised guest untouched when anonymised again', function () {
    $guest = Guest::factory()->create();
    $guest->anonymise();
    $anonymisedAt = $guest->fresh()->anonymised_at;

    $this->travel(1)->hour();
    $guest->fresh()->anonymise();

    expect($guest->fresh()->anonymised_at->equalTo($anonymisedAt))->toBeTrue();
});

it('creates the replacement model through the factory when one is configured', function () {
    config()->set('lodgekit.models.guest', CustomGuest::class);

    $guest = Guest::factory()->create();

    expect($guest)->toBeInstanceOf(CustomGuest::class)
        ->and(ModelMap::resolve('guest'))->toBe(CustomGuest::class);
});
