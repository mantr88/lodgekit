<?php

declare(strict_types=1);

namespace Lodgekit\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Lodgekit\Database\Factories\GuestFactory;
use Lodgekit\ModelMap;

/**
 * The person who stays in the unit and is responsible for a reservation.
 *
 * @property int $id
 * @property string $name
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $notes
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 */
class Guest extends Model
{
    /** @use HasFactory<GuestFactory> */
    use HasFactory;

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

    protected static function newFactory(): GuestFactory
    {
        return GuestFactory::new();
    }
}
