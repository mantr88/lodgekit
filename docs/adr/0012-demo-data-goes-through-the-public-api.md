# Demo data is created through the public PHP API

`lodgekit:demo-data` fills an empty install with data around today for a demo panel and screenshots. Room types, units and guests are created directly, but reservations and reservation actions go through the public PHP API, so the demo obeys the same overbooking guard and leaves the same Action history as real use. Inserting rows directly would be shorter and could show states the product cannot reach.

## Consequences

- Each stay is created and then walked to its status at plausible moments in the property's time zone, never later than now.
- Actions are performed outside the panel, so they name no staff member.
