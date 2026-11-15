<?php

declare(strict_types=1);

namespace Lodgekit\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Lodgekit\Database\Factories\RoomTypeFactory;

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
