<?php

declare(strict_types=1);

namespace Lodgekit\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Lodgekit\Filament\Pages\PropertySettings;
use Lodgekit\Lodgekit;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sends staff to the property settings page until the property has been set up.
 * Lodgekit resources add it to their route middleware.
 */
class EnsurePropertyIsConfigured
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! Lodgekit::hasProperty()) {
            return redirect()->to(PropertySettings::getUrl());
        }

        return $next($request);
    }
}
