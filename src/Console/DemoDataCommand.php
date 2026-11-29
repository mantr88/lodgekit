<?php

declare(strict_types=1);

namespace Lodgekit\Console;

use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
use Symfony\Component\Console\Input\InputOption;

/**
 * Fills an empty install with believable data around today, for the demo panel and screenshots.
 *
 * Room types, units and guests are created directly; reservations and reservation actions go through the
 * public PHP API, so the demo data obeys the same overbooking guard and leaves the same Action history as
 * real use. Each stay is created and walked to its status at plausible
 * moments in the property's time zone (booked days ahead, checked in on the arrival day, checked out on the
 * departure day), never later than now. Actions are performed outside the panel and name no staff member.
 */
final class DemoDataCommand extends Command
{
    /**
     * The demo guests, one per stay in the order of {@see self::STAYS}: name, email, phone and notes.
     */
    public const array GUESTS = [
        ['Олена Коваленко', 'olena.kovalenko@example.com', '+380501234501', null],
        ['Андрій Шевченко', 'andrii.shevchenko@example.com', '+380671234502', 'Приїде пізно ввечері'],
        ['Марія Бондаренко', 'maria.bondarenko@example.com', '+380931234503', null],
        ['Іван Мельник', 'ivan.melnyk@example.com', '+380501234504', 'Подорожує з собакою'],
        ['Софія Ткаченко', 'sofia.tkachenko@example.com', '+380671234505', 'Потрібне дитяче ліжечко'],
        ['Дмитро Кравченко', 'dmytro.kravchenko@example.com', '+380931234506', null],
        ['Наталія Олійник', 'natalia.oliinyk@example.com', '+380501234507', null],
        ['Василь Поліщук', 'vasyl.polishchuk@example.com', '+380671234508', 'Просить ранній сніданок'],
        ['Юлія Лисенко', 'yulia.lysenko@example.com', '+380931234509', null],
        ['Богдан Мороз', 'bohdan.moroz@example.com', '+380501234510', null],
        ['Катерина Гриценко', 'kateryna.hrytsenko@example.com', '+380671234511', null],
        ['Тарас Павленко', 'taras.pavlenko@example.com', '+380931234512', 'Їдуть на річницю весілля'],
        ['Ірина Савчук', 'iryna.savchuk@example.com', '+380501234513', null],
        ['Максим Руденко', 'maksym.rudenko@example.com', '+380671234514', null],
        ['Оксана Кушнір', 'oksana.kushnir@example.com', '+380931234515', null],
        ['Павло Мартинюк', 'pavlo.martyniuk@example.com', '+380501234516', 'Відрядження, потрібен рахунок'],
    ];

    /**
     * Room types with their units: name, max adults, max occupancy, base price in minor units, unit names.
     */
    private const array ROOM_TYPES = [
        ['Single', 1, 2, 90000, [301]],
        ['Double', 2, 3, 150000, [101, 102, 103]],
        ['Family suite', 4, 5, 280000, [201, 202]],
    ];

    /**
     * The demo stays: unit name, arrival and departure as days from today, the status they end in,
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

    /** Days before the arrival that a stay is booked. */
    private const int BOOKED_DAYS_AHEAD = 5;

    /** The hour of the day at which a no-show is marked, the day after the arrival. */
    private const int NO_SHOW_HOUR = 10;

    /** The hour of the day at which a stay is booked, confirmed or cancelled. */
    private const int OFFICE_HOUR = 10;

    protected $name = 'lodgekit:demo';

    public function __construct()
    {
        parent::__construct();

        $this->setDescription((string) __('lodgekit::demo.description'));
    }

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

        foreach (self::STAYS as $index => [$unitName, $arrival, $departure, $status, $adults, $children]) {
            try {
                DB::transaction(fn () => $this->createStay(
                    $property,
                    $units[$unitName],
                    self::GUESTS[$index % count(self::GUESTS)],
                    $today->addDays($arrival),
                    $today->addDays($departure),
                    $status,
                    $adults,
                    $children,
                ));
                $created++;
            } catch (ValidationException $e) {
                $this->components->warn((string) __('lodgekit::demo.skipped', ['unit' => $unitName, 'reason' => $e->getMessage()]));
            }
        }

        $this->components->info((string) __('lodgekit::demo.done', ['reservations' => $created]));

        return self::SUCCESS;
    }

    /**
     * @return list<list<mixed>>
     */
    protected function getOptions(): array
    {
        return [
            ['force', null, InputOption::VALUE_NONE, (string) __('lodgekit::demo.force')],
        ];
    }

    private function reservationsExist(): bool
    {
        /** @var class-string<Reservation> $model */
        $model = ModelMap::resolve('reservation');

        return $model::query()->withoutGlobalScopes()->exists();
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
     * @return array<int, Unit> the units by name
     */
    private function createUnits(): array
    {
        /** @var class-string<RoomType> $roomTypeModel */
        $roomTypeModel = ModelMap::resolve('room_type');
        /** @var class-string<Unit> $unitModel */
        $unitModel = ModelMap::resolve('unit');

        $units = [];

        foreach (self::ROOM_TYPES as [$name, $maxAdults, $maxOccupancy, $basePrice, $unitNames]) {
            $roomType = $roomTypeModel::query()->firstOrCreate(['name' => $name], [
                'max_adults' => $maxAdults,
                'max_occupancy' => $maxOccupancy,
                'base_price' => $basePrice,
            ]);

            foreach ($unitNames as $unitName) {
                $units[$unitName] = $unitModel::query()->firstOrCreate(['name' => (string) $unitName], [
                    'room_type_id' => $roomType->id,
                    'is_withdrawn' => false,
                ]);
            }
        }

        return $units;
    }

    /**
     * Creates the guest and the stay as pending and walks the stay to its final status through reservation
     * actions, each at a plausible moment in the property's time zone.
     *
     * @param  array{0: string, 1: string, 2: string, 3: string|null}  $guestDetails
     *
     * @throws UnitNotAvailable
     * @throws ValidationException
     */
    private function createStay(Property $property, Unit $unit, array $guestDetails, CarbonImmutable $arrival, CarbonImmutable $departure, ReservationStatus $status, int $adults, int $children): void
    {
        /** @var class-string<Guest> $guestModel */
        $guestModel = ModelMap::resolve('guest');

        $booked = $this->notLaterThanNow($arrival->subDays(self::BOOKED_DAYS_AHEAD)->setTime(self::OFFICE_HOUR, 0));

        $reservation = $this->at($booked, function () use ($guestModel, $guestDetails, $unit, $arrival, $departure, $adults, $children): Reservation {
            [$name, $email, $phone, $notes] = $guestDetails;

            $guest = $guestModel::query()->create([
                'name' => $name,
                'email' => $email,
                'phone' => $phone,
                'notes' => $notes,
            ]);

            return Lodgekit::createReservation([
                'unit_id' => $unit->id,
                'guest_id' => $guest->id,
                'arrival_date' => $arrival->toDateString(),
                'departure_date' => $departure->toDateString(),
                'adults' => $adults,
                'children' => $children,
                'status' => ReservationStatus::Pending,
            ]);
        });

        foreach ($this->actionsTo($status) as $action) {
            $moment = $this->momentOf($action, $property, $booked, $arrival, $departure);

            $this->at($moment, fn (): Reservation => Lodgekit::performReservationAction($reservation, $action));
        }
    }

    /**
     * When the action plausibly happened: booking and confirmation days before the arrival, check-in on the
     * arrival day, check-out on the departure day, a no-show the day after the arrival, a cancellation
     * before the arrival. Never later than now.
     */
    private function momentOf(ReservationActionType $action, Property $property, CarbonImmutable $booked, CarbonImmutable $arrival, CarbonImmutable $departure): CarbonImmutable
    {
        $moment = match ($action) {
            ReservationActionType::CheckIn => $arrival->setTime($property->check_in_hour, 0),
            ReservationActionType::CheckOut => $departure->setTime($property->check_out_hour, 0),
            ReservationActionType::MarkNoShow => $arrival->addDay()->setTime(self::NO_SHOW_HOUR, 0),
            default => $booked->addDay(),
        };

        return $this->notLaterThanNow($moment);
    }

    private function notLaterThanNow(CarbonImmutable $moment): CarbonImmutable
    {
        $now = CarbonImmutable::now();

        return $moment->greaterThan($now) ? $now : $moment;
    }

    /**
     * Runs the callback as if it were the given moment, so records get believable timestamps.
     *
     * @template T
     *
     * @param  Closure(): T  $callback
     * @return T
     */
    private function at(CarbonImmutable $moment, Closure $callback): mixed
    {
        // Older Carbon clears the test time after the callback instead of restoring the one that was set
        $previous = CarbonImmutable::getTestNow();

        try {
            return CarbonImmutable::withTestNow($moment, $callback);
        } finally {
            CarbonImmutable::setTestNow($previous);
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
