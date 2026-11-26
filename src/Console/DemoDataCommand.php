<?php

declare(strict_types=1);

namespace Lodgekit\Console;

use Illuminate\Console\Command;
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Exceptions\UnitNotAvailable;
use Lodgekit\Lodgekit;
use Lodgekit\ModelMap;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Property;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;

/**
 * Fills an empty install with believable data around today, for the demo panel and screenshots.
 *
 * Everything goes through the public PHP API, so the demo data obeys the same overbooking guard and
 * leaves the same Action history as real use. Actions are performed outside the panel and name no staff member.
 */
final class DemoDataCommand extends Command
{
    /**
     * Room types with their units: name, max adults, max occupancy, base price in minor units, room numbers.
     * A unit is named after its room number.
     */
    private const array ROOM_TYPES = [
        ['Single', 1, 2, 90000, [301]],
        ['Double', 2, 3, 150000, [101, 102, 103]],
        ['Family suite', 4, 5, 280000, [201, 202]],
    ];

    /**
     * The demo stays: room number, arrival and departure as days from today, the status they end in,
     * adults and children. Arrivals today and overdue, in-house, departures today and overdue,
     * checked-out, cancelled and no-show stays, and a few ahead.
     */
    private const array STAYS = [
        // Arrivals: today (confirmed and pending) and overdue
        [101, 0, 3, ReservationStatus::Confirmed, 2, 0],
        [102, 0, 2, ReservationStatus::Pending, 2, 1],
        [103, -1, 2, ReservationStatus::Confirmed, 2, 0],

        // In-house
        [201, -2, 2, ReservationStatus::CheckedIn, 3, 1],
        [202, -1, 3, ReservationStatus::CheckedIn, 2, 2],
        [301, -3, 1, ReservationStatus::CheckedIn, 1, 0],

        // Departures: today and overdue
        [102, -2, 0, ReservationStatus::CheckedIn, 2, 0],
        [103, -4, -1, ReservationStatus::CheckedIn, 2, 0],

        // History
        [101, -6, -3, ReservationStatus::CheckedOut, 2, 1],
        [301, -8, -5, ReservationStatus::CheckedOut, 1, 0],
        [103, -9, -6, ReservationStatus::NoShow, 2, 0],

        // Ahead
        [101, 3, 6, ReservationStatus::Confirmed, 2, 0],
        [202, 4, 7, ReservationStatus::Confirmed, 4, 1],
        [102, 5, 8, ReservationStatus::Cancelled, 2, 0],
        [201, 3, 6, ReservationStatus::Cancelled, 3, 0],
        [301, 2, 4, ReservationStatus::Pending, 1, 0],
    ];

    protected $signature = 'lodgekit:demo {--force : Run even though reservations already exist}';

    protected $description = 'Fill an empty install with demo data: a property, room types, units, guests and reservations around today';

    public function handle(): int
    {
        if (! $this->option('force') && $this->reservationsExist()) {
            $this->components->error((string) __('lodgekit::demo.refused'));

            return self::FAILURE;
        }

        $property = Lodgekit::findProperty() ?? $this->createProperty();
        $units = $this->createUnits();

        $today = $property->today();
        $created = 0;

        foreach (self::STAYS as [$room, $arrival, $departure, $status, $adults, $children]) {
            try {
                $this->createStay($units[$room], $today->addDays($arrival)->toDateString(), $today->addDays($departure)->toDateString(), $status, $adults, $children);
                $created++;
            } catch (UnitNotAvailable) {
                $this->components->warn((string) __('lodgekit::demo.skipped', ['unit' => $room]));
            }
        }

        $this->components->info((string) __('lodgekit::demo.done', ['reservations' => $created]));

        return self::SUCCESS;
    }

    private function reservationsExist(): bool
    {
        /** @var class-string<Reservation> $model */
        $model = ModelMap::resolve('reservation');

        return $model::query()->exists();
    }

    private function createProperty(): Property
    {
        return Lodgekit::createProperty([
            'name' => 'Villa Rosa',
            'address' => 'Shevchenka St 12, Lviv',
            'timezone' => 'Europe/Kyiv',
            'currency' => 'UAH',
            'check_in_hour' => 14,
            'check_out_hour' => 12,
        ]);
    }

    /**
     * @return array<int, Unit> the units by room number
     */
    private function createUnits(): array
    {
        /** @var class-string<RoomType> $roomTypeModel */
        $roomTypeModel = ModelMap::resolve('room_type');
        /** @var class-string<Unit> $unitModel */
        $unitModel = ModelMap::resolve('unit');

        $units = [];

        foreach (self::ROOM_TYPES as [$name, $maxAdults, $maxOccupancy, $basePrice, $rooms]) {
            $roomType = $roomTypeModel::query()->firstOrCreate(['name' => $name], [
                'max_adults' => $maxAdults,
                'max_occupancy' => $maxOccupancy,
                'base_price' => $basePrice,
            ]);

            foreach ($rooms as $room) {
                $units[$room] = $unitModel::query()->firstOrCreate(['name' => (string) $room], [
                    'room_type_id' => $roomType->id,
                    'is_withdrawn' => false,
                ]);
            }
        }

        return $units;
    }

    /**
     * Creates the stay as pending and walks it to its final status through reservation actions.
     *
     * @throws UnitNotAvailable
     */
    private function createStay(Unit $unit, string $arrival, string $departure, ReservationStatus $status, int $adults, int $children): void
    {
        /** @var class-string<Guest> $guestModel */
        $guestModel = ModelMap::resolve('guest');

        $reservation = Lodgekit::createReservation([
            'unit_id' => $unit->id,
            'guest_id' => $guestModel::factory()->create()->id,
            'arrival_date' => $arrival,
            'departure_date' => $departure,
            'adults' => $adults,
            'children' => $children,
            'status' => ReservationStatus::Pending,
        ]);

        foreach ($this->actionsTo($status) as $action) {
            Lodgekit::performReservationAction($reservation, $action);
        }
    }

    /**
     * @return list<ReservationActionType>
     */
    private function actionsTo(ReservationStatus $status): array
    {
        return match ($status) {
            ReservationStatus::Pending => [],
            ReservationStatus::Confirmed => [ReservationActionType::Confirm],
            ReservationStatus::CheckedIn => [ReservationActionType::Confirm, ReservationActionType::CheckIn],
            ReservationStatus::CheckedOut => [ReservationActionType::Confirm, ReservationActionType::CheckIn, ReservationActionType::CheckOut],
            ReservationStatus::Cancelled => [ReservationActionType::Cancel],
            ReservationStatus::NoShow => [ReservationActionType::MarkNoShow],
        };
    }
}
