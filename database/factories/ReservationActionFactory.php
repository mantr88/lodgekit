<?php

declare(strict_types=1);

namespace Lodgekit\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\ModelMap;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationAction;

/**
 * A recorded entry of the Action history. It only records: it does not move the reservation (that is
 * what `Lodgekit::performReservationAction()` is for).
 *
 * @extends Factory<ReservationAction>
 */
class ReservationActionFactory extends Factory
{
    protected $model = ReservationAction::class;

    /**
     * @return class-string<ReservationAction>
     */
    public function modelName(): string
    {
        /** @var class-string<ReservationAction> */
        return ModelMap::resolve('reservation_action');
    }

    public function definition(): array
    {
        /** @var class-string<Reservation> $reservationClass */
        $reservationClass = ModelMap::resolve('reservation');

        return [
            'reservation_id' => $reservationClass::factory(),
            'action' => ReservationActionType::Confirm,
            'from_status' => ReservationStatus::Pending,
            'to_status' => ReservationStatus::Confirmed,
            'staff_type' => null,
            'staff_id' => null,
            'performed_at' => now('UTC')->toImmutable(),
        ];
    }

    /**
     * Records the action with its own from and to statuses, on a reservation that is in the resulting status.
     * A reservation given with `for($reservation)` is kept, in any order of calls; it is then up to the
     * caller to hand over one that is in the resulting status.
     */
    public function action(ReservationActionType $action): static
    {
        /** @var class-string<Reservation> $reservationClass */
        $reservationClass = ModelMap::resolve('reservation');

        return $this->state(fn (array $attributes): array => [
            'reservation_id' => $attributes['reservation_id'] instanceof Factory
                ? $reservationClass::factory()->status($action->toStatus())
                : $attributes['reservation_id'],
            'action' => $action,
            'from_status' => $action->fromStatuses()[0],
            'to_status' => $action->toStatus(),
        ]);
    }
}
