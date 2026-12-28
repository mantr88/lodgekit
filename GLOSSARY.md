# Lodgekit

A booking engine for small lodging properties (guest houses, mini-hotels) inside a Filament panel. It tracks which units are occupied on which nights and moves reservations through their stay.

## Language

### Inventory

**Property**:
One lodging business at one address, owning its room types and through them its units. It sets the time zone, currency and check-in/check-out hours. The free edition holds exactly one property, which exists only once staff have set it up explicitly; until then nothing else in Lodgekit can be used. Its currency can no longer change once any reservation exists.
_Avoid_: Hotel, object, establishment, tenant

**Unit**:
A single physical lodging space that can be occupied by one party at a time, such as room 102.
_Avoid_: Room, номер, apartment

**Withdrawn unit**:
A unit taken off sale indefinitely by the owner. It receives no new reservations; reservations it already holds remain and are flagged for staff.
_Avoid_: Out of order (reserved for housekeeping), inactive, closed, disabled

**Room type**:
A category of interchangeable units sharing capacity and base price, such as "Double".
_Avoid_: Category, room category, class

**Max adults**:
The most adults a unit of a room type may hold under one reservation. Never exceeded, whoever creates the reservation.

**Max occupancy**:
The most people, adults and children together, a unit of a room type may hold, including any extra beds or cots the owner is willing to provide. Never exceeded; to allow more, the owner changes the room type.
_Avoid_: Capacity (ambiguous between the two limits)

**Base price**:
The current price of one night in a unit of a room type, in the property's single currency. Changing it never affects existing reservations.
_Avoid_: Rack rate, default price

### Reservations

**Reservation**:
A commitment to occupy exactly one specific unit for one continuous range of nights. It always names its unit; the room type is derived from that unit. A party taking two units holds two reservations. Reservations are never deleted, only cancelled; a unit, room type or guest can be deleted only while no reservation refers to it. Its dates always state actual occupancy: an early check-out, early check-in or extension changes them, and no separate original plan is kept, except the departure date as it stood before check-out, so a same-day undo can restore it.
_Avoid_: Booking, order, unassigned reservation, group booking

**Reference**:
The short, unguessable code that identifies a reservation to the guest and to staff, assigned at creation and never changed.
_Avoid_: Booking number, confirmation number, ID

**Pending**:
A reservation the property is holding for a guest who has not yet committed. It occupies its nights exactly like a confirmed one and stays until staff confirm or cancel it.
_Avoid_: Tentative, hold, option, draft

**Confirmed**:
A reservation the guest has committed to, not yet checked in.

**Checked in**:
A reservation whose guest is currently staying in the unit.
_Avoid_: In-house as a status name (in-house is a view, not a status)

**Checked out**:
A reservation whose guest has left. It keeps occupying its (past) nights for history. The check-out can be undone only on the day it happened.

**Cancelled**:
A reservation withdrawn before check-in. It occupies no nights. Staff may reopen it.

**No-show**:
A reservation whose guest never arrived, marked by staff on or after the arrival date (before it, the guest's refusal is a cancellation). It occupies no nights. Staff may reopen it.

**Nightly rate**:
The price of each night of a reservation that has no price of its own, agreed for that reservation. It starts as the room type's base price at creation and staff may change it. It may be zero, for a free stay.
_Avoid_: Price, tariff, rate plan

**Reservation total**:
The sum of the prices of its nights. Lodgekit never stores it, so changing the dates changes the total.
_Avoid_: Amount due, balance (those belong to payments)

**Night**:
The unit of occupancy and pricing: one calendar date on which a guest sleeps in a unit, in the property's time zone.
_Avoid_: Day, slot

**Claimed night**:
A night of one unit that is taken: by a reservation or, where an extension allows it, for a purpose of its own. The unit is not free on it and cannot be deleted while it has one. Only nights claimed by reservations count towards occupancy.

**Arrival date**:
The first night of a reservation.
_Avoid_: Check-in date, start date

**Departure date**:
The date the guest leaves; it is not itself a night of the reservation. Two reservations on one unit do not conflict when one's departure date is the other's arrival date.
_Avoid_: Check-out date, end date

**Check-in / Check-out**:
The events of the guest actually arriving and leaving, recorded when staff perform them. The property's check-in and check-out hours are informational and never affect availability.
_Avoid_: Using these words for the planned arrival or departure date

**Reservation action**:
A staff event that moves a reservation to a status: Confirm → Confirmed, Check-in → Checked in, Check-out → Checked out, Cancel → Cancelled, Mark no-show → No-show. Two corrective actions exist: Reopen (Cancelled or No-show → Confirmed) and Undo check-out (Checked out → Checked in, same day only); both pass the availability check. Statuses never change except through an action. The action is the transition; the status is the state it leaves behind.

### People

**Guest**:
The person who stays in the unit and is responsible for a reservation. Every reservation has exactly one guest; a guest may have many reservations over time. Contact details are optional and not unique.
_Avoid_: Customer, client, booker, lead guest

**Anonymised guest**:
A guest whose personal details have been irreversibly erased on request, while their reservations remain for history and occupancy.
_Avoid_: Deleted guest

**Party size**:
How many people stay under a reservation, counted as adults and children. Companions are counted, not recorded individually.
_Avoid_: Occupants, pax, guests (plural, for headcount)

**Staff**:
Any user of the panel who manages the property. Lodgekit defines no roles of its own; what staff may do is decided by the host application.
_Avoid_: Admin, receptionist, operator, user

**Action history**:
The record, on each reservation, of which staff member performed which reservation action and when. Every action is kept in order, repeats included (Cancel, Reopen, Cancel shows three entries). Creating the reservation and editing its fields are not part of it. An action performed outside the panel, such as by a console command, names no staff member.
_Avoid_: Audit log, activity log

### Daily operations

**Arrivals**:
Pending and confirmed reservations whose arrival date is today or earlier. Those with an earlier date are overdue.

**Departures**:
Checked-in reservations whose departure date is today or earlier. Those with an earlier date are overdue.

**In-house**:
All checked-in reservations, whatever their dates. A view, not a status.

**Overdue**:
A reservation whose expected staff action (check-in or check-out) has not happened by its date. It stays visible until staff act; nothing is resolved automatically.
_Avoid_: Late, expired, stale

**Occupancy**:
For a given night, the share of units not withdrawn that are occupied by a reservation.
_Avoid_: Load, utilisation
