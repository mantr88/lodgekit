# Changelog

All notable changes to `lodgekit` will be documented in this file.

## v0.1.0 - 2026-12-21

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
