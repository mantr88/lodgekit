<?php

declare(strict_types=1);

namespace Lodgekit\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\Rule;
use Lodgekit\Database\Factories\UnitFactory;
use Lodgekit\ModelMap;

/**
 * A single physical lodging space that can be occupied by one party at a time (GLOSSARY.md).
 *
 * @property int $id
 * @property int $room_type_id
 * @property string $name
 * @property bool $is_withdrawn
 * @property-read RoomType $roomType
 */
class Unit extends Model
{
    /**
     * @use HasFactory<UnitFactory>
     */
    use HasFactory;

    protected $table = 'units';

    protected $fillable = [
        'name',
        'room_type_id',
        'is_withdrawn',
    ];

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function validationRules(?int $ignoreId = null): array
    {
        /** @var class-string<RoomType> $roomTypeClass */
        $roomTypeClass = ModelMap::resolve('room_type');
        $roomTypeTable = (new $roomTypeClass)->getTable();

        /** @var class-string<Unit> $unitClass */
        $unitClass = ModelMap::resolve('unit');
        $unitTable = (new $unitClass)->getTable();

        return [
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique($unitTable, 'name')->ignore($ignoreId),
            ],
            'room_type_id' => [
                'required',
                'integer',
                Rule::exists($roomTypeTable, 'id'),
            ],
            'is_withdrawn' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return BelongsTo<RoomType, $this>
     */
    public function roomType(): BelongsTo
    {
        /** @var class-string<RoomType> $model */
        $model = ModelMap::resolve('room_type');

        return $this->belongsTo($model, 'room_type_id');
    }

    /**
     * @return HasMany<Reservation, $this>
     */
    public function reservations(): HasMany
    {
        /** @var class-string<Reservation> $model */
        $model = ModelMap::resolve('reservation');

        return $this->hasMany($model, 'unit_id');
    }

    /**
     * @return HasMany<ReservationNight, $this>
     */
    public function reservationNights(): HasMany
    {
        /** @var class-string<ReservationNight> $model */
        $model = ModelMap::resolve('reservation_night');

        return $this->hasMany($model, 'unit_id');
    }

    /**
     * Whether the unit is currently withdrawn from sale.
     */
    public function isWithdrawn(): bool
    {
        return (bool) $this->is_withdrawn;
    }

    /**
     * Take the unit off sale indefinitely.
     */
    public function withdraw(): static
    {
        $this->is_withdrawn = true;
        $this->save();

        return $this;
    }

    /**
     * Return a withdrawn unit to sale.
     */
    public function returnToSale(): static
    {
        $this->is_withdrawn = false;
        $this->save();

        return $this;
    }

    protected static function newFactory(): UnitFactory
    {
        return UnitFactory::new();
    }

    protected function casts(): array
    {
        return [
            'room_type_id' => 'integer',
            'is_withdrawn' => 'boolean',
        ];
    }
}
