<?php

namespace Lodgekit\Tests\Support;

use Filament\Pages\Page;
use Lodgekit\Http\Middleware\EnsurePropertyIsConfigured;

/**
 * Stands in for the Lodgekit resources that arrive in later tickets.
 */
class GuardedPage extends Page
{
    protected static string | array $routeMiddleware = [EnsurePropertyIsConfigured::class];

    protected static bool $shouldRegisterNavigation = false;
}
