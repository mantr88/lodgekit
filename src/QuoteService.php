<?php

declare(strict_types=1);

namespace Lodgekit;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use Lodgekit\Exceptions\PropertyNotConfigured;
use Lodgekit\Models\RoomType;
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
     * @throws PropertyNotConfigured
     * @throws InvalidArgumentException
     */
    public function quote(
        RoomType | int $roomType,
        DateTimeInterface | string $arrival,
        DateTimeInterface | string $departure,
    ): Money {
        $property = Lodgekit::property();
        $roomTypeModel = $this->resolveRoomType($roomType);

        $arrivalDate = $this->parseDate($arrival, $property->timezone);
        $departureDate = $this->parseDate($departure, $property->timezone);

        if ($departureDate->lte($arrivalDate)) {
            throw new InvalidArgumentException('Departure date must be after arrival date.');
        }

        $nights = (int) $arrivalDate->diffInDays($departureDate);
        $totalMinorUnits = $roomTypeModel->base_price * $nights;

        return Money::of($totalMinorUnits, $property->currency);
    }

    /**
     * Resolves a RoomType model instance.
     */
    protected function resolveRoomType(RoomType | int $roomType): RoomType
    {
        if ($roomType instanceof RoomType) {
            return $roomType;
        }

        /** @var class-string<RoomType> $model */
        $model = ModelMap::resolve('room_type');

        /** @var RoomType */
        return $model::query()->findOrFail($roomType);
    }

    /**
     * Parses a date input into CarbonImmutable at start of day in the property timezone.
     */
    protected function parseDate(DateTimeInterface | string $date, string $timezone): CarbonImmutable
    {
        $formatted = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;

        return CarbonImmutable::parse($formatted, $timezone)->startOfDay();
    }
}
