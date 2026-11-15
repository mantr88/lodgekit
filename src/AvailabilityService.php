<?php

declare(strict_types=1);

namespace Lodgekit;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;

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
     *
     * @param  DateTimeInterface|string|array<string>  $arrivalDateOrNights
     */
    public function isUnitFree(
        Unit | int $unit,
        DateTimeInterface | string | array $arrivalDateOrNights,
        DateTimeInterface | string | null $departureDate = null,
        Reservation | int | null $ignoreReservation = null,
    ): bool {
        Lodgekit::property();

        $unitModel = $this->resolveUnit($unit);
        if (! $unitModel instanceof Unit || $unitModel->isWithdrawn()) {
            return false;
        }

        $nights = $this->resolveNights($arrivalDateOrNights, $departureDate);
        if ($nights === null || count($nights) === 0) {
            return false;
        }

        /** @var class-string<ReservationNight> $nightModel */
        $nightModel = ModelMap::resolve('reservation_night');

        $query = $nightModel::query()
            ->where('unit_id', $unitModel->id)
            ->whereIn('night', $nights);

        if ($ignoreReservation !== null) {
            $ignoreId = $ignoreReservation instanceof Model ? $ignoreReservation->getKey() : $ignoreReservation;
            $query->where('reservation_id', '!=', $ignoreId);
        }

        return ! $query->exists();
    }

    /**
     * Alias for isUnitFree (GLOSSARY.md).
     *
     * @param  DateTimeInterface|string|array<string>  $arrivalDateOrNights
     */
    public function isFree(
        Unit | int $unit,
        DateTimeInterface | string | array $arrivalDateOrNights,
        DateTimeInterface | string | null $departureDate = null,
        Reservation | int | null $ignoreReservation = null,
    ): bool {
        return $this->isUnitFree($unit, $arrivalDateOrNights, $departureDate, $ignoreReservation);
    }

    /**
     * Finds the first conflicting reservation occupying any of the requested nights on the unit.
     *
     * @param  DateTimeInterface|string|array<string>  $arrivalDateOrNights
     */
    public function findConflictingReservation(
        Unit | int $unit,
        DateTimeInterface | string | array $arrivalDateOrNights,
        DateTimeInterface | string | null $departureDate = null,
        Reservation | int | null $ignoreReservation = null,
    ): ?Reservation {
        $unitModel = $this->resolveUnit($unit);
        if (! $unitModel instanceof Unit) {
            return null;
        }

        $nights = $this->resolveNights($arrivalDateOrNights, $departureDate);
        if ($nights === null || count($nights) === 0) {
            return null;
        }

        /** @var class-string<ReservationNight> $nightModel */
        $nightModel = ModelMap::resolve('reservation_night');

        $query = $nightModel::query()
            ->where('unit_id', $unitModel->id)
            ->whereIn('night', $nights)
            ->with('reservation');

        if ($ignoreReservation !== null) {
            $ignoreId = $ignoreReservation instanceof Model ? $ignoreReservation->getKey() : $ignoreReservation;
            $query->where('reservation_id', '!=', $ignoreId);
        }

        /** @var ReservationNight|null $conflict */
        $conflict = $query->first();

        return $conflict?->reservation;
    }

    /**
     * Finds which units of a room type are free and fit a party size for given dates (GLOSSARY.md, ADR-0001).
     * Withdrawn units are never offered.
     *
     * @param  int|array{adults?: int, children?: int}  $adultsOrPartySize
     * @return Collection<int, Unit>
     */
    public function freeUnits(
        RoomType | int $roomType,
        DateTimeInterface | string $arrivalDate,
        DateTimeInterface | string $departureDate,
        int | array $adultsOrPartySize = 1,
        int $children = 0,
    ): Collection {
        Lodgekit::property();

        /** @var class-string<Unit> $unitClass */
        $unitClass = ModelMap::resolve('unit');

        $roomTypeModel = $this->resolveRoomType($roomType);
        if (! $roomTypeModel instanceof RoomType) {
            /** @var Collection<int, Unit> */
            return $unitClass::query()->whereRaw('1 = 0')->get();
        }

        if (is_array($adultsOrPartySize)) {
            $adults = (int) ($adultsOrPartySize['adults'] ?? 1);
            $children = (int) ($adultsOrPartySize['children'] ?? 0);
        } else {
            $adults = $adultsOrPartySize;
        }

        // Capacity check: room type must fit party size
        if ($adults < 1 || $adults > $roomTypeModel->max_adults || $children < 0 || ($adults + $children) > $roomTypeModel->max_occupancy) {
            /** @var Collection<int, Unit> */
            return $unitClass::query()->whereRaw('1 = 0')->get();
        }

        $nights = $this->resolveNights($arrivalDate, $departureDate);
        if ($nights === null || count($nights) === 0) {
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
     * Alias for freeUnits (GLOSSARY.md).
     *
     * @param  int|array{adults?: int, children?: int}  $adultsOrPartySize
     * @return Collection<int, Unit>
     */
    public function freeUnitsForRoomType(
        RoomType | int $roomType,
        DateTimeInterface | string $arrivalDate,
        DateTimeInterface | string $departureDate,
        int | array $adultsOrPartySize = 1,
        int $children = 0,
    ): Collection {
        return $this->freeUnits($roomType, $arrivalDate, $departureDate, $adultsOrPartySize, $children);
    }

    /**
     * Alias for freeUnits (GLOSSARY.md).
     *
     * @param  int|array{adults?: int, children?: int}  $adultsOrPartySize
     * @return Collection<int, Unit>
     */
    public function availableUnits(
        RoomType | int $roomType,
        DateTimeInterface | string $arrivalDate,
        DateTimeInterface | string $departureDate,
        int | array $adultsOrPartySize = 1,
        int $children = 0,
    ): Collection {
        return $this->freeUnits($roomType, $arrivalDate, $departureDate, $adultsOrPartySize, $children);
    }

    /**
     * Resolves nights array from arrival/departure dates or precomputed nights.
     *
     * @param  DateTimeInterface|string|array<string>  $arrivalDateOrNights
     * @return list<string>|null
     */
    public function resolveNights(
        DateTimeInterface | string | array $arrivalDateOrNights,
        DateTimeInterface | string | null $departureDate = null,
    ): ?array {
        if (is_array($arrivalDateOrNights)) {
            /** @var list<string> */
            return array_values($arrivalDateOrNights);
        }

        $property = Lodgekit::property();
        $timezone = $property->timezone;

        $arrival = CarbonImmutable::parse((string) $arrivalDateOrNights, $timezone)->startOfDay();

        if ($departureDate === null) {
            return [$arrival->toDateString()];
        }

        $departure = CarbonImmutable::parse((string) $departureDate, $timezone)->startOfDay();

        if ($departure->lte($arrival)) {
            return null;
        }

        $nights = [];
        $cursor = $arrival;
        while ($cursor->lt($departure)) {
            $nights[] = $cursor->toDateString();
            $cursor = $cursor->addDay();
        }

        return $nights;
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

    /**
     * Allows static invocations on the service.
     *
     * @param  array<mixed>  $arguments
     */
    public static function __callStatic(string $method, array $arguments): mixed
    {
        /** @var self $instance */
        $instance = app(static::class);

        return $instance->$method(...$arguments);
    }
}
