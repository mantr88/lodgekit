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
 * Returns the price of a stay for a room type and dates, in the property currency.
 */
class QuoteService
{
    /**
     * Returns the price of a stay for a room type and dates, in the property currency, from the bound pricing
     * contract: base price times nights without an extension (GLOSSARY.md, ADR-0004, ADR-0015).
     *
     * @param  int|null  $adults  null when the party size is not known
     *
     * @throws PropertyNotConfigured
     * @throws InvalidArgumentException
     */
    public function quote(
        RoomType | int $roomType,
        DateTimeInterface | string $arrival,
        DateTimeInterface | string $departure,
        ?int $adults = null,
        int $children = 0,
    ): Money {
        $property = Lodgekit::property();
        $roomTypeModel = $this->resolveRoomType($roomType);

        $arrivalDate = $this->parseDate($arrival, $property->timezone);
        $departureDate = $this->parseDate($departure, $property->timezone);

        if ($departureDate->lte($arrivalDate)) {
            throw new InvalidArgumentException('Departure date must be after arrival date.');
        }

        return Money::of(
            Lodgekit::pricing()->quote($roomTypeModel, $arrivalDate, $departureDate, $adults, $children),
            $property->currency,
        );
    }

    protected function resolveRoomType(RoomType | int $roomType): RoomType
    {
        if ($roomType instanceof RoomType) {
            return $roomType;
        }

        $model = ModelMap::resolve('room_type');

        /** @var RoomType */
        return $model::query()->findOrFail($roomType);
    }

    protected function parseDate(DateTimeInterface | string $date, string $timezone): CarbonImmutable
    {
        $formatted = $date instanceof DateTimeInterface ? $date->format('Y-m-d') : $date;

        return CarbonImmutable::parse($formatted, $timezone)->startOfDay();
    }
}
