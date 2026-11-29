<?php

declare(strict_types=1);

namespace Lodgekit\Enums;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Lodgekit\ModelMap;
use Lodgekit\Models\Reservation;

/**
 * The ready-made views of reservations for the front desk (GLOSSARY.md, "Daily operations").
 * The value is the key of the view's Filament resource configuration.
 */
enum DailyOperationsView: string
{
    case Arrivals = 'arrivals';
    case InHouse = 'in-house';
    case Departures = 'departures';

    /**
     * The key of the view's labels in the translation files.
     */
    public function translationKey(): string
    {
        return match ($this) {
            self::Arrivals => 'arrivals',
            self::InHouse => 'in_house',
            self::Departures => 'departures',
        };
    }

    /**
     * Narrows reservations to those the view lists, today being a date in the property's time zone.
     *
     * @template TQuery of Builder<Reservation>
     *
     * @param  TQuery  $query
     * @return TQuery
     */
    public function scope(Builder $query, CarbonImmutable $today): Builder
    {
        return match ($this) {
            self::Arrivals => $query
                ->whereIn('status', [ReservationStatus::Pending->value, ReservationStatus::Confirmed->value])
                ->whereDate('arrival_date', '<=', $today->toDateString()),
            self::InHouse => $query
                ->where('status', ReservationStatus::CheckedIn->value),
            self::Departures => $query
                ->where('status', ReservationStatus::CheckedIn->value)
                ->whereDate('departure_date', '<=', $today->toDateString()),
        };
    }

    /**
     * How many reservations the view lists, by the same scope as the view itself, so the dashboard and the view agree.
     */
    public function count(CarbonImmutable $today): int
    {
        /** @var class-string<Reservation> $model */
        $model = ModelMap::resolve('reservation');

        return $this->scope($model::query(), $today)->count();
    }

    /**
     * Whether the view marks reservations whose expected staff action (check-in or check-out) has not happened
     * by its date (GLOSSARY.md, "Overdue"). In-house has no expected action.
     */
    public function tracksOverdue(): bool
    {
        return $this !== self::InHouse;
    }

    public function isOverdue(Reservation $reservation, CarbonImmutable $today): bool
    {
        // Dates are compared as calendar dates, so no time zone can shift them
        return match ($this) {
            self::Arrivals => $reservation->arrival_date->toDateString() < $today->toDateString(),
            self::Departures => $reservation->departure_date->toDateString() < $today->toDateString(),
            self::InHouse => false,
        };
    }
}
