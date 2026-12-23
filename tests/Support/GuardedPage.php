<?php

namespace Lodgekit\Tests\Support;

use Filament\Pages\Page;
use Lodgekit\Http\Middleware\EnsurePropertyIsConfigured;

class GuardedPage extends Page
{
    protected static string | array $routeMiddleware = [EnsurePropertyIsConfigured::class];

    protected static bool $shouldRegisterNavigation = false;
}
