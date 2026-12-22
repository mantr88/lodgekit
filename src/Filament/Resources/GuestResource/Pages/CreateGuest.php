<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Resources\GuestResource\Pages;

use Filament\Resources\Pages\CreateRecord;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Lodgekit\Filament\Resources\GuestResource;

class CreateGuest extends CreateRecord
{
    protected static string $resource = GuestResource::class;

    // Filament's "Create :label" cannot decline the label, which Ukrainian needs here ("гостя", not "гість")
    #[Unexposed]
    public function getTitle(): string | Htmlable
    {
        return __('lodgekit::guest.actions.create.title');
    }
}
