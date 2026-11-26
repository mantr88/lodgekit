<?php

declare(strict_types=1);

namespace Lodgekit\Models;

use Carbon\CarbonImmutable;
use Filament\Models\Contracts\HasName;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Lodgekit\Database\Factories\ReservationActionFactory;
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Lodgekit;
use Lodgekit\ModelMap;
use LogicException;

/**
 * One entry of a reservation's Action history: which staff member performed which reservation action and when
 * (GLOSSARY.md). Append-only; the time is stored in UTC.
 *
 * @property int $id
 * @property int $reservation_id
 * @property ReservationActionType $action
 * @property ReservationStatus $from_status
 * @property ReservationStatus $to_status
 * @property string|null $staff_type
 * @property int|string|null $staff_id
 * @property CarbonImmutable $performed_at
 * @property-read Reservation $reservation
 * @property-read Model|null $staff
 */
class ReservationAction extends Model
{
    /** @use HasFactory<ReservationActionFactory> */
    use HasFactory;

    public $timestamps = false;

    protected $table = 'reservation_actions';

    protected $fillable = [
        'reservation_id',
        'action',
        'from_status',
        'to_status',
        'staff_type',
        'staff_id',
        'performed_at',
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
     * @return MorphTo<Model, $this>
     */
    public function staff(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * The moment of the action in the property's time zone.
     */
    public function performedAtInPropertyTimezone(): CarbonImmutable
    {
        return CarbonImmutable::parse((string) $this->getRawOriginal('performed_at'), 'UTC')
            ->setTimezone(Lodgekit::property()->timezone);
    }

    /**
     * Who performed the action: null outside the panel, a marker for a staff user the host application
     * has deleted since.
     */
    public function staffName(): ?string
    {
        if ($this->staff_type === null || $this->staff_id === null) {
            return null;
        }

        $class = Relation::getMorphedModel($this->staff_type) ?? $this->staff_type;
        $staff = is_a($class, Model::class, true) ? $class::query()->find($this->staff_id) : null;

        if (! $staff instanceof Model) {
            return (string) __('lodgekit::reservation.history.deleted_user');
        }

        if ($staff instanceof HasName) {
            return $staff->getFilamentName();
        }

        $name = $staff->getAttribute('name');

        return is_string($name) && $name !== '' ? $name : '#' . $staff->getKey();
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('A recorded reservation action cannot be changed.');
        });

        static::deleting(function (): never {
            throw new LogicException('A recorded reservation action cannot be deleted.');
        });
    }

    protected static function newFactory(): ReservationActionFactory
    {
        return ReservationActionFactory::new();
    }

    protected function casts(): array
    {
        return [
            'reservation_id' => 'integer',
            'action' => ReservationActionType::class,
            'from_status' => ReservationStatus::class,
            'to_status' => ReservationStatus::class,
            'performed_at' => 'immutable_datetime',
        ];
    }
}
