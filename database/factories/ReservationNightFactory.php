<?php

declare(strict_types=1);

namespace Lodgekit\Database\Factories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Lodgekit\ModelMap;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;

/**
 * A bare night row, for tests of the overbooking guard. It hangs on a confirmed one-night reservation that
 * the reservation factory has not inserted nights for, so the row is exactly that reservation's single night.
 * The unit and the night default to the reservation's unit and arrival date.
 *
 * To attach a night to an existing reservation that already holds its nights, pass `for($reservation)` and an
 * explicit `night` (and `unit_id`, if it differs); the default night would collide with the one already held.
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
            'reservation_id' => $reservationClass::factory()
                ->withoutAfterCreating()
                ->state(fn (array $attributes): array => [
                    'departure_date' => CarbonImmutable::parse($attributes['arrival_date'])->addDay()->toDateString(),
                ]),
        ];
    }

    /**
     * Takes the unit and the night that were not given from the reservation, loaded once.
     */
    public function configure(): static
    {
        return $this->afterMaking(function (ReservationNight $night): void {
            if ($night->getAttribute('unit_id') !== null && $night->getAttribute('night') !== null) {
                return;
            }

            /** @var class-string<Reservation> $reservationClass */
            $reservationClass = ModelMap::resolve('reservation');
            $reservation = $reservationClass::query()->findOrFail($night->reservation_id);

            if ($night->getAttribute('unit_id') === null) {
                $night->unit_id = $reservation->unit_id;
            }

            if ($night->getAttribute('night') === null) {
                $night->night = $reservation->arrival_date;
            }
        });
    }
}
