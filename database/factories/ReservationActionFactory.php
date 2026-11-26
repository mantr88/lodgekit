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
     * Records the action with its own from and to statuses.
     */
    public function action(ReservationActionType $action): static
    {
        return $this->state(fn (): array => [
            'action' => $action,
            'from_status' => $action->fromStatuses()[0],
            'to_status' => $action->toStatus(),
        ]);
    }
}
