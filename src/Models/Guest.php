<?php

declare(strict_types=1);

namespace Lodgekit\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Lodgekit\Database\Factories\GuestFactory;
use Lodgekit\ModelMap;
use LogicException;

/**
 * The person who stays in the unit and is responsible for a reservation.
 *
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $notes
 * @property CarbonImmutable|null $anonymised_at
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Guest extends Model
{
    /** @use HasFactory<GuestFactory> */
    use HasFactory;

    /** Stored in place of the name; the displayed placeholder is translated. */
    public const ANONYMISED_NAME = 'Anonymised guest';

    protected $table = 'guests';

    protected $fillable = [
        'name',
        'email',
        'phone',
        'notes',
    ];

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function validationRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string'],
        ];
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        /** @var class-string<Reservation> $model */
        $model = ModelMap::resolve('reservation');

        return $this->hasMany($model, 'guest_id');
    }

    public function isAnonymised(): bool
    {
        return $this->anonymised_at !== null;
    }

    /**
     * Irreversibly erases the guest's personal details on request, keeping their reservations (GLOSSARY.md).
     */
    public function anonymise(): void
    {
        if ($this->isAnonymised()) {
            return;
        }

        $this->forceFill([
            'name' => self::ANONYMISED_NAME,
            'email' => null,
            'phone' => null,
            'notes' => null,
            'anonymised_at' => now(),
        ])->save();
    }

    /**
     * The fixed placeholder name stands in for the stored one once the guest is anonymised.
     *
     * @return Attribute<string, string>
     */
    protected function name(): Attribute
    {
        return Attribute::get(fn (mixed $value): mixed => $this->isAnonymised()
            ? __('lodgekit::guest.anonymised_name')
            : $value);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'anonymised_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        // An anonymised guest can never be edited back into a real person.
        static::updating(function (self $guest): void {
            if ($guest->getOriginal('anonymised_at') !== null && $guest->isDirty()) {
                throw new LogicException('An anonymised guest cannot be changed.');
            }
        });
    }

    protected static function newFactory(): GuestFactory
    {
        return GuestFactory::new();
    }
}
