<?php

declare(strict_types=1);

namespace Lodgekit\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Lodgekit\Database\Factories\ReservationFactory;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Lodgekit;
use Lodgekit\ModelMap;
use Lodgekit\Support\Reference;
use LogicException;

/**
 * A commitment to occupy exactly one specific unit for one continuous range of nights (GLOSSARY.md).
 *
 * @property int $id
 * @property int $unit_id
 * @property int $guest_id
 * @property string $reference
 * @property ReservationStatus $status
 * @property CarbonImmutable $arrival_date
 * @property CarbonImmutable $departure_date
 * @property CarbonImmutable|null $departure_date_before_checkout
 * @property int $adults
 * @property int $children
 * @property int $nightly_rate
 * @property string|null $created_by_type
 * @property int|null $created_by_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Unit $unit
 * @property-read Guest $guest
 * @property-read RoomType|null $roomType
 * @property-read Model|null $createdBy
 * @property-read int $nights
 * @property-read int $total
 */
class Reservation extends Model
{
    /** @use HasFactory<ReservationFactory> */
    use HasFactory;

    protected $table = 'reservations';

    protected $fillable = [
        'unit_id',
        'guest_id',
        'reference',
        'status',
        'arrival_date',
        'departure_date',
        'departure_date_before_checkout',
        'adults',
        'children',
        'nightly_rate',
        'created_by_type',
        'created_by_id',
    ];

    /**
     * Creates a reservation through the domain entry point (issue 08).
     *
     * @param  array<string, mixed>  $attributes
     */
    public static function createReservation(array $attributes, ?Model $createdBy = null): static
    {
        /** @var static */
        return Lodgekit::createReservation($attributes, $createdBy);
    }

    /**
     * Looks up a reservation by Reference, normalising input (GLOSSARY.md).
     */
    public static function findByReference(string $reference): ?static
    {
        $normalized = Reference::normalize($reference);

        /** @var static|null */
        return static::query()->where('reference', $normalized)->first();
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

    /**
     * @return BelongsTo<Guest, $this>
     */
    public function guest(): BelongsTo
    {
        /** @var class-string<Guest> $model */
        $model = ModelMap::resolve('guest');

        return $this->belongsTo($model, 'guest_id');
    }

    /**
     * @return HasMany<ReservationNight, $this>
     */
    public function occupiedNights(): HasMany
    {
        /** @var class-string<ReservationNight> $model */
        $model = ModelMap::resolve('reservation_night');

        return $this->hasMany($model, 'reservation_id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The room type derived from the unit (GLOSSARY.md).
     */
    public function getRoomTypeAttribute(): ?RoomType
    {
        return $this->unit->roomType;
    }

    /**
     * Number of nights between arrival date and departure date (GLOSSARY.md).
     */
    public function getNightsAttribute(): int
    {
        return (int) $this->arrival_date->diffInDays($this->departure_date);
    }

    /**
     * Nightly rate times nights, never stored independently (GLOSSARY.md).
     */
    public function getTotalAttribute(): int
    {
        return $this->nightly_rate * $this->nights;
    }

    public function nights(): int
    {
        return $this->nights;
    }

    public function total(): int
    {
        return $this->total;
    }

    protected static function booted(): void
    {
        static::updating(function (self $reservation): void {
            if ($reservation->isDirty('reference')) {
                throw new LogicException('The reservation reference cannot be changed.');
            }
        });
    }

    protected static function newFactory(): ReservationFactory
    {
        return ReservationFactory::new();
    }

    protected function casts(): array
    {
        return [
            'unit_id' => 'integer',
            'guest_id' => 'integer',
            'status' => ReservationStatus::class,
            'arrival_date' => 'immutable_date',
            'departure_date' => 'immutable_date',
            'departure_date_before_checkout' => 'immutable_date',
            'adults' => 'integer',
            'children' => 'integer',
            'nightly_rate' => 'integer',
            'created_by_id' => 'integer',
        ];
    }
}
