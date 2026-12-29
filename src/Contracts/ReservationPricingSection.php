<?php

declare(strict_types=1);

namespace Lodgekit\Contracts;

use Filament\Schemas\Components\Component;

/**
 * Public PHP API: the pricing section of the reservation form and view. An extension binds its own
 * implementation in the container from its service provider; without one, NightlyRatePricingSection is bound
 * (ADR-0015). To replace only the form or only the view, subclass that one and override one method.
 *
 * Both methods return a new component on every call. It is used on the pages of the reservation resource and
 * wherever its form or view is opened in a modal, so read sibling fields with Get rather than from a page.
 */
interface ReservationPricingSection
{
    /**
     * The section of the create and edit form.
     *
     * The state of its dehydrated fields reaches ReservationPricing::reservationSaved() among the attributes
     * of the change. They are validated like any other field, so a required one makes staff decide before the
     * reservation is saved. The form is filled from the reservation's own attributes: a field holding data of
     * the extension fills itself, for example with afterStateHydrated().
     *
     * Get reads room_type_id, unit_id, arrival_date, departure_date, adults and children, and the section is
     * rendered again when any of them changes. When the room type changes, the form sets nightly_rate to its
     * base price; a section without that field can ignore it, as it is not submitted.
     */
    public function form(): Component;

    /**
     * The section of the view page. The record is the reservation.
     */
    public function infolist(): Component;
}
