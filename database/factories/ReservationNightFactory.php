<?php

declare(strict_types=1);

namespace Lodgekit\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\ModelMap;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;

/**
 * A bare night row, for tests of the overbooking guard. The reservation it hangs on is created cancelled,
 * so that the reservation factory has not already claimed its nights; pass `for($reservation)` to attach
 * the night to an existing reservation.
 *
 * @extends Factory<ReservationNight>
 */
class ReservationNightFactory extends Factory
{
    protected $model = ReservationNight::class;

    /**
     * @return class-string<ReservationNight>
     */
    public function modelName(): string
    {
        /** @var class-string<ReservationNight> */
        return ModelMap::resolve('reservation_night');
    }

    public function definition(): array
    {
        /** @var class-string<Reservation> $reservationClass */
        $reservationClass = ModelMap::resolve('reservation');

        return [
            'reservation_id' => $reservationClass::factory()->status(ReservationStatus::Cancelled),
            'unit_id' => fn (array $attributes): int => $reservationClass::query()->findOrFail($attributes['reservation_id'])->unit_id,
            'night' => fn (array $attributes): string => $reservationClass::query()->findOrFail($attributes['reservation_id'])->arrival_date->toDateString(),
        ];
    }
}
