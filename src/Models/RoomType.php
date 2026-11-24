<?php

declare(strict_types=1);

namespace Lodgekit\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;
use Lodgekit\Database\Factories\RoomTypeFactory;
use Lodgekit\ModelMap;

/**
 * A category of interchangeable units sharing capacity and base price (GLOSSARY.md).
 *
 * @property int $id
 * @property string $name
 * @property int $max_adults
 * @property int $max_occupancy
 * @property int $base_price
 */
class RoomType extends Model
{
    /**
     * @use HasFactory<RoomTypeFactory>
     */
    use HasFactory;

    protected $table = 'room_types';

    protected $fillable = [
        'name',
        'max_adults',
        'max_occupancy',
        'base_price',
    ];

    /**
     * @return HasMany<Unit, $this>
     */
    public function units(): HasMany
    {
        /** @var class-string<Unit> $model */
        $model = ModelMap::resolve('unit');

        return $this->hasMany($model, 'room_type_id');
    }

    /**
     * Reservations on any unit of this room type (the room type of a reservation is derived from its unit).
     *
     * @return HasManyThrough<Reservation, Unit, $this>
     */
    public function reservations(): HasManyThrough
    {
        /** @var class-string<Reservation> $reservationModel */
        $reservationModel = ModelMap::resolve('reservation');
        /** @var class-string<Unit> $unitModel */
        $unitModel = ModelMap::resolve('unit');

        return $this->hasManyThrough($reservationModel, $unitModel, 'room_type_id', 'unit_id');
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function validationRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'max_adults' => ['required', 'integer', 'min:1'],
            'max_occupancy' => ['required', 'integer', 'gte:max_adults'],
            'base_price' => ['required', 'integer', 'min:0'],
        ];
    }

    protected static function newFactory(): RoomTypeFactory
    {
        return RoomTypeFactory::new();
    }

    protected function casts(): array
    {
        return [
            'max_adults' => 'integer',
            'max_occupancy' => 'integer',
            'base_price' => 'integer',
        ];
    }
}
