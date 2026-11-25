<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources;

use Filament\Resources\ResourceConfiguration;
use Lodgekit\Enums\DailyOperationsView;

/**
 * One registration of the daily operations resource: its key names the view it shows.
 */
class DailyOperationsConfiguration extends ResourceConfiguration
{
    public function view(): DailyOperationsView
    {
        return DailyOperationsView::from($this->getKey());
    }
}
