<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Concerns;

use Filament\Notifications\Notification;
use Filament\Support\Components\Attributes\Exposed;
use Lodgekit\Filament\Resources\ReservationResource;

/**
 * For pages and tables that show the reservation actions.
 *
 * A reservation can change under an open page (another tab, another member of staff) while its button is still on
 * screen. Filament then refuses to mount the now-hidden action without a word and simply re-renders; this says why
 * (ADR-0008).
 */
trait ExplainsStaleReservationActions
{
    /**
     * @param  array<string, mixed>  $arguments
     * @param  array<string, mixed>  $context
     */
    #[Exposed]
    public function mountAction(string $name, array $arguments = [], array $context = []): mixed
    {
        $result = parent::mountAction($name, $arguments, $context);

        if (str_starts_with($name, ReservationResource::ACTION_NAME_PREFIX) && $this->mountedActions === []) {
            Notification::make()
                ->warning()
                ->title(__('lodgekit::reservation.action_stale'))
                ->send();
        }

        return $result;
    }
}
