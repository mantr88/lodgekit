# Extensions price reservations through a contract, not through the model map

Another package may need to decide what the nights of a reservation cost. It could replace the Reservation and Room type models through the model map (ADR-0002), but the map has one entry per model and belongs to the host developer: an extension taking an entry would collide with the developer's own subclass, and two subclasses cannot both win. A replaced model also cannot say that a reservation was saved within the transaction that saved it.

So Lodgekit asks a `ReservationPricing` contract, bound in the container, for every total and quote, and tells it about every creation, edit and reservation action. The default implementation is nightly rate times nights, and base price times nights for a quote. Lodgekit binds it only when nothing else is bound, so the order of the service providers does not matter. The model map stays the host developer's.

## Consequences

- `reservationSaved()` runs inside the transaction of the change: an extension's data is saved with the reservation or not at all. It must keep its side effects in the database, as a deadlock reruns the transaction.
- A total is asked for one reservation at a time, so a list first hands all its reservations to `load()`. A host's own list does the same, or pays one call per row.
- Lodgekit stores no total and ships no migration: where an extension keeps its prices is its own matter. `nightly_rate` stays on the reservation.
- The form prefills the nightly rate with the base price, not with a quote divided by its nights, which would lose minor units.
- Only one extension can price reservations at a time.
- The pricing section of the form and view is bound the same way, as `ReservationPricingSection`, so that an extension with fields of its own does not replace the whole resource. It is a contract of its own: what a reservation costs does not depend on a panel.
