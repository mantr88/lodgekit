<?php

declare(strict_types=1);

namespace Lodgekit;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Lodgekit\Exceptions\PropertyNotConfigured;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;
use Lodgekit\Support\Occupancy;

/**
 * Public PHP API: AvailabilityService (GLOSSARY.md, ADR-0001, ADR-0003).
 *
 * Answers whether a unit is free for a range of nights, and which units of a room type
 * are free and fit a party size for given dates. Withdrawn units are never offered.
 */
class AvailabilityService
{
    /**
     * Answers whether a unit is free for a range of nights (GLOSSARY.md, ADR-0001, ADR-0003).
     * Withdrawn units are never free.
     *
     * @throws PropertyNotConfigured
     * @throws InvalidArgumentException
     */
    public function isUnitFree(
        Unit | int $unit,
        DateTimeInterface | string $arrival,
        DateTimeInterface | string $departure,
        Reservation | int | null $ignore = null,
    ): bool {
        $unitModel = $this->resolveUnit($unit);
        $this->resolveNights($arrival, $departure);

        if (! $unitModel instanceof Unit || $unitModel->isWithdrawn()) {
            return false;
        }

        return ! $this->findConflictingReservation($unitModel, $arrival, $departure, $ignore) instanceof Reservation;
    }

    /**
     * Finds which units of a room type are free and fit a party size for given dates (GLOSSARY.md, ADR-0001).
     * Withdrawn units are never offered.
     *
     * @return Collection<int, Unit>
     *
     * @throws PropertyNotConfigured
     * @throws InvalidArgumentException
     */
    public function freeUnits(
        RoomType | int $roomType,
        DateTimeInterface | string $arrival,
        DateTimeInterface | string $departure,
        int $adults,
        int $children = 0,
    ): Collection {
        /** @var class-string<Unit> $unitClass */
        $unitClass = ModelMap::resolve('unit');

        $roomTypeModel = $this->resolveRoomType($roomType);
        $nights = $this->resolveNights($arrival, $departure);

        if (! $roomTypeModel instanceof RoomType) {
            /** @var Collection<int, Unit> */
            return $unitClass::query()->whereRaw('1 = 0')->get();
        }

        // Capacity check: room type must fit party size
        if ($adults < 1 || $adults > $roomTypeModel->max_adults || $children < 0 || ($adults + $children) > $roomTypeModel->max_occupancy) {
            /** @var Collection<int, Unit> */
            return $unitClass::query()->whereRaw('1 = 0')->get();
        }

        /** @var class-string<ReservationNight> $nightModel */
        $nightModel = ModelMap::resolve('reservation_night');

        $occupiedUnitIds = $nightModel::query()
            ->whereIn('night', $nights)
            ->distinct()
            ->pluck('unit_id');

        /** @var Collection<int, Unit> */
        return $unitClass::query()
            ->where('room_type_id', $roomTypeModel->id)
            ->where('is_withdrawn', false)
            ->whereNotIn('id', $occupiedUnitIds)
            ->get();
    }

    /**
     * Occupancy of a night (GLOSSARY.md): of the units not withdrawn, how many are occupied by a reservation.
     * A withdrawn unit that still holds a reservation counts as neither.
     *
     * @throws PropertyNotConfigured
     */
    public function occupancy(DateTimeInterface | string $night): Occupancy
    {
        /** @var class-string<Unit> $unitClass */
        $unitClass = ModelMap::resolve('unit');
        /** @var class-string<ReservationNight> $nightModel */
        $nightModel = ModelMap::resolve('reservation_night');

        $date = $this->parseDate($night, Lodgekit::property()->timezone)->toDateString();

        $sellable = $unitClass::query()->where('is_withdrawn', false);

        return new Occupancy(
            occupied: (clone $sellable)
                ->whereIn('id', $nightModel::query()->where('night', $date)->select('unit_id'))
                ->count(),
            sellable: $sellable->count(),
        );
    }

    /**
     * Finds the first conflicting occupying reservation for a unit and dates, if any.
     *
     * @internal For use by Lodgekit core reservation entry point.
     *
     * @throws PropertyNotConfigured
     * @throws InvalidArgumentException
     */
    public function findConflictingReservation(
        Unit | int $unit,
        DateTimeInterface | string $arrival,
        DateTimeInterface | string $departure,
        Reservation | int | null $ignore = null,
    ): ?Reservation {
        $unitModel = $this->resolveUnit($unit);
        $nights = $this->resolveNights($arrival, $departure);

        if (! $unitModel instanceof Unit) {
            return null;
        }

        /** @var class-string<ReservationNight> $nightModel */
        $nightModel = ModelMap::resolve('reservation_night');

        $query = $nightModel::query()
            ->where('unit_id', $unitModel->id)
            ->whereIn('night', $nights)
            ->with('reservation');

        if ($ignore !== null) {
            $ignoreId = $ignore instanceof Model ? $ignore->getKey() : $ignore;
            $query->where('reservation_id', '!=', $ignoreId);
        }

        /** @var ReservationNight|null $conflict */
        $conflict = $query->first();

        return $conflict?->reservation;
    }

    /**
     * Resolves nights array for a date range in the property timezone.
     *
     * @return list<string>
     *
     * @throws PropertyNotConfigured
     * @throws InvalidArgumentException
     */
    protected function resolveNights(
        DateTimeInterface | string $arrival,
        DateTimeInterface | string $departure,
    ): array {
        $property = Lodgekit::property();
        $timezone = $property->timezone;

        $arrivalDate = $this->parseDate($arrival, $timezone);
        $departureDate = $this->parseDate($departure, $timezone);

        if ($departureDate->lte($arrivalDate)) {
            throw new InvalidArgumentException('Departure date must be after arrival date.');
        }

        $nights = [];
        $cursor = $arrivalDate;
        while ($cursor->lt($departureDate)) {
            $nights[] = $cursor->toDateString();
            $cursor = $cursor->addDay();
        }

        return $nights;
    }

    /**
     * Parses a date input into CarbonImmutable at start of day in the property timezone.
     */
    protected function parseDate(DateTimeInterface | string $date, string $timezone): CarbonImmutable
    {
        $formatted = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;

        return CarbonImmutable::parse($formatted, $timezone)->startOfDay();
    }

    /**
     * Resolves a Unit model instance.
     */
    protected function resolveUnit(Unit | int $unit): ?Unit
    {
        if ($unit instanceof Unit) {
            return $unit;
        }

        /** @var class-string<Unit> $model */
        $model = ModelMap::resolve('unit');

        return $model::query()->find($unit);
    }

    /**
     * Resolves a RoomType model instance.
     */
    protected function resolveRoomType(RoomType | int $roomType): ?RoomType
    {
        if ($roomType instanceof RoomType) {
            return $roomType;
        }

        /** @var class-string<RoomType> $model */
        $model = ModelMap::resolve('room_type');

        return $model::query()->find($roomType);
    }
}
