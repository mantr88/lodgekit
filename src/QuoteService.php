<?php

declare(strict_types=1);

namespace Lodgekit;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;
use Lodgekit\Support\Money;

/**
 * Public PHP API: QuoteService (GLOSSARY.md, ADR-0004).
 *
 * Returns base price times nights for a room type and dates, in the property currency.
 */
class QuoteService
{
    /**
     * Returns base price times nights for a room type and dates, in the property currency (GLOSSARY.md, ADR-0004).
     *
     *
     * @throws InvalidArgumentException
     */
    public function quote(
        RoomType | Unit | int $roomType,
        DateTimeInterface | string | int $arrivalDateOrNights,
        DateTimeInterface | string | null $departureDate = null,
    ): Money {
        $property = Lodgekit::property();
        $roomTypeModel = $this->resolveRoomType($roomType);

        if (is_int($arrivalDateOrNights)) {
            $nights = $arrivalDateOrNights;
            if ($nights < 1) {
                throw new InvalidArgumentException('Number of nights must be at least 1.');
            }
        } else {
            if ($departureDate === null) {
                throw new InvalidArgumentException('Departure date is required when arrival date is given.');
            }

            $nights = $this->nights($arrivalDateOrNights, $departureDate);
        }

        $totalMinorUnits = $roomTypeModel->base_price * $nights;

        return Money::of($totalMinorUnits, $property->currency);
    }

    /**
     * Alias for quote (GLOSSARY.md, ADR-0004).
     */
    public function calculate(
        RoomType | Unit | int $roomType,
        DateTimeInterface | string | int $arrivalDateOrNights,
        DateTimeInterface | string | null $departureDate = null,
    ): Money {
        return $this->quote($roomType, $arrivalDateOrNights, $departureDate);
    }

    /**
     * Alias for quote (GLOSSARY.md, ADR-0004).
     */
    public function for(
        RoomType | Unit | int $roomType,
        DateTimeInterface | string | int $arrivalDateOrNights,
        DateTimeInterface | string | null $departureDate = null,
    ): Money {
        return $this->quote($roomType, $arrivalDateOrNights, $departureDate);
    }

    /**
     * Calculates the number of nights between arrival date and departure date (GLOSSARY.md).
     *
     * @throws InvalidArgumentException
     */
    public function nights(
        DateTimeInterface | string $arrivalDate,
        DateTimeInterface | string $departureDate,
    ): int {
        $property = Lodgekit::property();
        $timezone = $property->timezone;

        $arrival = CarbonImmutable::parse((string) $arrivalDate, $timezone)->startOfDay();
        $departure = CarbonImmutable::parse((string) $departureDate, $timezone)->startOfDay();

        if ($departure->lte($arrival)) {
            throw new InvalidArgumentException('Departure date must be after arrival date.');
        }

        return (int) $arrival->diffInDays($departure);
    }

    /**
     * Resolves a RoomType model instance.
     */
    protected function resolveRoomType(RoomType | Unit | int $roomType): RoomType
    {
        if ($roomType instanceof RoomType) {
            return $roomType;
        }

        if ($roomType instanceof Unit) {
            return $roomType->roomType;
        }

        /** @var class-string<RoomType> $model */
        $model = ModelMap::resolve('room_type');

        /** @var RoomType */
        return $model::query()->findOrFail($roomType);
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
