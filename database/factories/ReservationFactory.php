<?php

declare(strict_types=1);

namespace Lodgekit\Database\Factories;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Collection;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\ModelMap;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\Unit;
use Lodgekit\Support\Reference;

/**
 * A reservation that occupies its nights when its status does. By default each one gets its own unit and
 * random dates, so reservations never overlap. To put several on a shared unit, give the dates explicitly
 * (for example with a `Sequence`), because random dates may overlap and the nights are claimed through the
 * overbooking guard's unique index.
 *
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    protected $model = Reservation::class;

    public function modelName(): string
    {
        /** @var class-string<Reservation> */
        return ModelMap::resolve('reservation');
    }

    public function definition(): array
    {
        /** @var class-string<Unit> $unitClass */
        $unitClass = ModelMap::resolve('unit');
        /** @var class-string<Guest> $guestClass */
        $guestClass = ModelMap::resolve('guest');

        $arrival = CarbonImmutable::parse(fake()->dateTimeBetween('+1 days', '+30 days')->format('Y-m-d'));
        $departure = $arrival->addDays(fake()->numberBetween(1, 5));

        return [
            'unit_id' => $unitClass::factory(),
            'guest_id' => $guestClass::factory(),
            'reference' => Reference::generate(),
            'status' => ReservationStatus::Confirmed,
            'arrival_date' => $arrival->toDateString(),
            'departure_date' => $departure->toDateString(),
            'departure_date_before_checkout' => null,
            'adults' => 1,
            'children' => 0,
            'nightly_rate' => 100000,
            'created_by_type' => null,
            'created_by_id' => null,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Reservation $reservation): void {
            if ($reservation->status->occupiesNights()) {
                /** @var class-string<ReservationNight> $nightModel */
                $nightModel = ModelMap::resolve('reservation_night');
                $arrival = $reservation->arrival_date;
                $departure = $reservation->departure_date;
                $nights = [];
                $current = $arrival;
                while ($current->lt($departure)) {
                    $nights[] = [
                        'reservation_id' => $reservation->id,
                        'unit_id' => $reservation->unit_id,
                        'night' => $current->toDateString(),
                    ];
                    $current = $current->addDay();
                }
                if (! empty($nights)) {
                    $nightModel::query()->insert($nights);
                }
            }
        });
    }

    /**
     * Skips the automatic insertion of night rows, so that nights can be created by hand.
     */
    public function withoutAfterCreating(): static
    {
        return $this->newInstance(['afterCreating' => new Collection]);
    }

    public function status(ReservationStatus $status): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => $status,
        ]);
    }
}
