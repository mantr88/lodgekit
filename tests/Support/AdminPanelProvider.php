<?php

namespace Lodgekit\Tests\Support;

use Filament\Panel;
use Filament\PanelProvider;
use Lodgekit\LodgekitPlugin;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->id('admin')
            ->path('admin')
            ->pages([GuardedPage::class])
            ->plugin(LodgekitPlugin::make()->navigationGroup('Stays'));
    }
}
