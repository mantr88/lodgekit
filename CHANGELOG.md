# Changelog

All notable changes to `lodgekit` will be documented in this file.

## v0.3.0 - 2026-12-30

Clearer dates and refusals, and options for touch screens. No migration: updating the package is enough.

- Dates shown on the screens and in the refusals read the same, with the month as a word in the app's language: `5 Jan 2027`, and `5 Jan 2027, 2:30 PM` with a time. Date fields still follow the browser.
- A refusal for taken nights writes nights in a row as one range, `5 Jan 2027 – 7 Jan 2027`.
- A refusal for too many people names the unit, its room type and the limit: `Unit 201 (Single) takes at most 2 guests.` An app that published the translations keeps its own text; it can add the `:unit` and `:room_type` placeholders to it.
- A refusal for taken nights names the unit and its room type too: `Unit 201 (Single) is not available for these nights (conflicts with reservation K7M2QX on 5 Jan 2027).` A published translation can use the new `:the_unit` placeholder.
- A refusal for nights claimed without a reservation no longer reads as if a guest had the unit: `Unit 201 (Single) is not available for these nights (taken without a reservation on 5 Jan 2027).`
- A `touchFriendly()` plugin option, off by default: on touch screens the close buttons of dialogs and notifications are larger, on every page of the panel. No asset to publish.
- A `fullScreenButton()` plugin option, off by default: a button in the top bar puts the panel into full screen, without the browser's address bar, and takes it out again. It needs `->spa()` on the panel, as a browser leaves full screen on every full page load. No asset to publish.

## v0.2.0 - 2026-12-29

Extension points. Without an extension, behaviour, screens and the public API stay as in v0.1.0. No migration: updating the package is enough.

- A `ReservationPricing` contract, bound in the container, gives every reservation total and quote. An extension binds its own to price nights differently, without replacing any model ([ADR-0015](docs/adr/0015-pricing-through-a-contract-not-the-model-map.md)).
- The contract is told about every creation, edit and reservation action, in the same transaction, with the reservation before and after and the attributes the caller passed.
- A `ReservationPricingSection` contract, bound in the container, gives the pricing section of the reservation form and view. An extension binds its own without replacing the resource; its fields reach the pricing contract, also from a modal on another page.
- `ReservationResource::withFormErrors()` accepts the state path of a form, so that a refusal appears at its field in a modal on another page too.
- A night can be claimed without a reservation, by an extension that makes `reservation_nights.reservation_id` nullable in its own migration. The unit is unavailable on a claimed night, the refusal names the nights, the unit cannot be deleted while it has one, and occupancy does not count them.
- `Lodgekit::quote()->quote()` accepts an optional party size.
- The reservation form prefills the nightly rate with the room type's base price instead of dividing a quote by its nights.
- The reservations list, the guest's reservations and the units list run the same number of queries however many rows they show.
- The reservation form works in a modal whatever the action is called and wherever it is nested: a new reservation takes Pending or Confirmed, and an existing one shows its Reference and keeps its status read-only.

## v0.1.0 - 2026-12-27

First public release: the free edition of Lodgekit, a booking engine for small lodging properties as a Filament 5 panel plugin. Requires PHP 8.3+, Laravel 12 or 13, Filament 5.12.1+ and the `intl` extension.

### Property and inventory

- One property per install, with name, address, time zone, currency and check-in and check-out hours, edited on a settings page in the panel. It exists only after explicit setup; until then the other Lodgekit pages lead to the settings page. The currency is locked once any reservation exists.
- Room types with max adults, max occupancy and a base price, stored as integer minor units ([ADR-0004](docs/adr/0004-money-as-integer-minor-units.md)).
- Units with a name unique within the property. A unit can be withdrawn from sale and returned to sale; a withdrawn unit stays listed and is marked.
- Guests with a required name and optional email, phone and notes. The guest page lists their reservations. Anonymise erases a guest's personal details and keeps their reservations.

### Reservations

- A reservation names one guest and one unit for a continuous range of nights, with party size, nightly rate and a six-character Reference. The total is the nightly rate times the nights and is never stored.
- An exact overbooking guard: a unit cannot hold two reservations for the same night, enforced by the database as well as checked in PHP, also under concurrent requests ([ADR-0003](docs/adr/0003-overbooking-guard-via-night-rows.md)). Back-to-back stays are allowed; Cancelled and No-show reservations occupy nothing.
- Reservation actions: Confirm, Check-in, Check-out, Cancel, Mark no-show, Reopen and Undo check-out, with early check-in and early check-out. Any other status change is refused in the domain. Each action is kept in the action history with the staff member and the time.
- The reservation form offers only the units that are free for the chosen dates and fit the party size, and prefills the nightly rate from the quote. Reservations are never deleted, and room types, units and guests that a reservation refers to cannot be deleted.

### Daily operations

- Arrivals, In-house and Departures views, with overdue rows and reservations on withdrawn units flagged. Each view can be hidden or relabelled through the plugin.
- A dashboard widget with today's arrivals, departures, in-house guests and tonight's occupancy.
- "Today" is always computed in the property's time zone.

### For developers

- A public PHP API through `Lodgekit\Lodgekit`: the property, reservations and their actions, and the availability and quote services. It works inside and outside the panel.
- A model map in the package config to replace any Lodgekit model with your own subclass ([ADR-0002](docs/adr/0002-model-map-in-package-config.md)).
- No roles of its own: access follows the host application's policies.
- `lodgekit:install` publishes the config and migrations and stops before publishing when the host already has a table Lodgekit would create.
- `lodgekit:demo` fills an empty install with demo data around today.
- Factories for every model.
- English and Ukrainian translations.
- Tested on SQLite, MySQL and PostgreSQL.
