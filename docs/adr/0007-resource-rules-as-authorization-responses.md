# Domain rules on resources override Filament's authorization responses

Some things are refused whatever the host application's policies say: reservations are never deleted, an anonymised guest is never edited, and the daily operations views neither create nor delete. Each is an override of the `get*AuthorizationResponse()` method, not of `can*()`. Filament's actions ask for the response, the `can*()` methods derive from it, and from Filament 5.8 page actions consult only the responses; an overridden `canDelete()` would be bypassed by a delete action a host adds.

## Consequences

- Custom actions are not authorized automatically. Every reservation action calls `authorize()` with the same check as Edit, because it changes the reservation.
- Lodgekit defines no roles. When the host has a policy for the property model it decides who opens the Property page, otherwise every panel user may.
