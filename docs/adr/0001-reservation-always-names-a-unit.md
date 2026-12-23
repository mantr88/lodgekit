# A reservation always names a specific unit

Larger property-management systems reserve a room type and assign the unit later. Lodgekit targets small properties, where staff name the unit at once, so every reservation is for exactly one unit and one continuous range of nights, and there is no "unassigned" state. This keeps the availability check exact and simple (one unit, one date range) and gives every reservation a row on a future tape chart. Selling by room type is a convenience on top: the availability service picks a free unit that fits the party.

## Consequences

- Availability is checked per unit, never by counting units of a type.
- A party taking two units holds two reservations; any grouping is a separate concept added later, not a change to reservations.
- Moving a guest to another unit before check-in is an edit of the reservation; history of moves is not kept.
- Withdrawing a unit does not freeze its reservations: one that stays on the withdrawn unit remains editable, while moving a reservation onto a withdrawn unit is refused.
