<?php

declare(strict_types=1);

namespace Lodgekit\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Lodgekit\Database\Factories\ReservationFactory;
use Lodgekit\Enums\ReservationActionType;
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
 * @property int|string|null $created_by_id
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $updated_at
 * @property-read Unit $unit
 * @property-read Guest $guest
 * @property-read RoomType|null $roomType
 * @property-read Model|null $createdBy
 * @property-read Collection<int, ReservationAction> $actions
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
     * Looks up a reservation by Reference, normalising input (GLOSSARY.md).
     */
    public static function findByReference(string $reference): ?static
    {
        $normalized = Reference::normalize($reference);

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
     * The Action history, oldest first (GLOSSARY.md).
     *
     * @return HasMany<ReservationAction, $this>
     */
    public function actions(): HasMany
    {
        /** @var class-string<ReservationAction> $model */
        $model = ModelMap::resolve('reservation_action');

        return $this->hasMany($model, 'reservation_id')->orderBy('performed_at')->orderBy('id');
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function createdBy(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The latest recorded action of a kind, if any.
     */
    public function latestAction(ReservationActionType $type): ?ReservationAction
    {
        // A list loads the histories with its rows, so that asking each row costs no query
        if ($this->relationLoaded('actions')) {
            return $this->actions->last(fn (ReservationAction $action): bool => $action->action === $type);
        }

        return $this->actions()
            ->reorder()
            ->where('action', $type->value)
            ->orderByDesc('performed_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * The actual check-in time, in the property's time zone: read from the latest Check-in action.
     */
    public function checkedInAt(): ?CarbonImmutable
    {
        if (! in_array($this->status, [ReservationStatus::CheckedIn, ReservationStatus::CheckedOut], true)) {
            return null;
        }

        return $this->latestAction(ReservationActionType::CheckIn)?->performedAtInPropertyTimezone();
    }

    /**
     * The actual check-out time, in the property's time zone: read from the latest Check-out action.
     */
    public function checkedOutAt(): ?CarbonImmutable
    {
        if ($this->status !== ReservationStatus::CheckedOut) {
            return null;
        }

        return $this->latestAction(ReservationActionType::CheckOut)?->performedAtInPropertyTimezone();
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
     * The price of the nights, from the bound pricing contract (nightly rate times nights without an
     * extension); Lodgekit never stores it (GLOSSARY.md).
     */
    public function getTotalAttribute(): int
    {
        return Lodgekit::pricing()->total($this);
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
        ];
    }
}
