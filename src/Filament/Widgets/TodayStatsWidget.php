<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Widgets;

use Filament\Support\Icons\Heroicon;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Lodgekit\Enums\DailyOperationsView;
use Lodgekit\Filament\Resources\ReservationResource;
use Lodgekit\Lodgekit;

/**
 * At-a-glance numbers for today on the panel dashboard. Arrivals, departures and in-house are counted by the
 * same scopes as the views of the same name, so each number is the length of its view.
 */
class TodayStatsWidget extends StatsOverviewWidget
{
    protected static ?int $sort = -10;

    /**
     * Nothing to count before the property is set up, and nothing to show to staff who may not see reservations.
     */
    public static function canView(): bool
    {
        return Lodgekit::hasProperty() && ReservationResource::canViewAny();
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $property = Lodgekit::property();
        $today = $property->today();
        $occupancy = Lodgekit::availability()->occupancy($today);
        $percentage = $occupancy->percentage();

        return [
            Stat::make(__('lodgekit::dashboard.stats.arrivals'), DailyOperationsView::Arrivals->count($today))
                ->icon(Heroicon::OutlinedArrowRightEndOnRectangle),
            Stat::make(__('lodgekit::dashboard.stats.departures'), DailyOperationsView::Departures->count($today))
                ->icon(Heroicon::OutlinedArrowLeftStartOnRectangle),
            Stat::make(__('lodgekit::dashboard.stats.in_house'), DailyOperationsView::InHouse->count($today))
                ->icon(Heroicon::OutlinedHome),
            Stat::make(__('lodgekit::dashboard.stats.occupancy'), $percentage === null ? __('lodgekit::dashboard.occupancy_none') : $percentage . '%')
                ->description($occupancy->occupied . ' / ' . $occupancy->sellable)
                ->icon(Heroicon::OutlinedChartPie),
        ];
    }
}
