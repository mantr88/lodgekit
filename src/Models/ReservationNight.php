<?php

declare(strict_types=1);

namespace Lodgekit\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Lodgekit\Database\Factories\ReservationNightFactory;
use Lodgekit\ModelMap;

/**
 * One claimed night of a unit: a reservation's or, where an extension allows it, one without a reservation (ADR-0003).
 *
 * @property int $id
 * @property int|null $reservation_id
 * @property int $unit_id
 * @property CarbonImmutable $night
 * @property-read Reservation|null $reservation
 * @property-read Unit $unit
 */
class ReservationNight extends Model
{
    /** @use HasFactory<ReservationNightFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'reservation_nights';

    protected $fillable = [
        'reservation_id',
        'unit_id',
        'night',
    ];

    /**
     * @return BelongsTo<Reservation, $this>
     */
    public function reservation(): BelongsTo
    {
        /** @var class-string<Reservation> $model */
        $model = ModelMap::resolve('reservation');

        return $this->belongsTo($model, 'reservation_id');
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        /** @var class-string<Unit> $model */
        $model = ModelMap::resolve('unit');

        return $this->belongsTo($model, 'unit_id');
    }

    protected static function newFactory(): ReservationNightFactory
    {
        return ReservationNightFactory::new();
    }

    protected function casts(): array
    {
        return [
            'reservation_id' => 'integer',
            'unit_id' => 'integer',
            'night' => 'immutable_date',
        ];
    }
}
