---
status: accepted
---

# The overbooking guard is a unique index on one row per occupied night

Two staff members can book overlapping nights of one unit at the same moment, and the buyer's database may be SQLite, MySQL/MariaDB or Postgres. Row locks do not exist on SQLite, and exclusion constraints exist only on Postgres, so neither can be the guarantee. Instead, every Pending, Confirmed, Checked in or Checked out reservation owns one row per night in `reservation_nights` (`reservation_id`, `unit_id`, `night`), with a unique index on (`unit_id`, `night`). The database refuses the second claim of a night on every engine, whatever the application code does. The table is named after nights rather than occupancy, because **Occupancy** in `GLOSSARY.md` means a share of units.

## Considered options

- **Transaction plus a row lock on the unit, then overlap check.** Correct on MySQL and Postgres, but SQLite has no row locks: it serialises writers on the whole file, and a deferred transaction that reads and then writes can fail with `SQLITE_BUSY` instead of waiting. It would need engine-specific configuration and would leave correctness depending on code discipline.
- **Postgres exclusion constraint on a date range.** The strongest guard on one engine, but it needs a second mechanism everywhere else, so two code paths to test and to trust.

## Consequences

- A night is a calendar date in the property's time zone. The departure date is not a night, so back-to-back reservations never collide.
- Reservation create, date change, unit change and every action that starts or stops occupying (Cancel, Mark no-show, Reopen, Undo check-out) write the rows in the same transaction as the reservation. Cancelled and No-show reservations hold no rows. Reopen claims the nights again and is refused if they were taken meanwhile.
- The unique index guarantees that no two claims of a night exist; it cannot guarantee that the rows match the reservation's dates. That part is application-enforced, so all writes go through the one domain entry point (issue 08), and a test asserts the rows always equal the reservation's nights.
- Cost: one row per night per reservation (a 30-night stay is 30 rows), acceptable at small-property scale.
- Losing a race surfaces as `UniqueConstraintViolationException`. The entry point catches it outside the transaction (Postgres aborts a transaction after a violation), looks up the conflicting reservation, and reports the same "unit not available for these nights" refusal as the ordinary pre-check, naming the conflicting nights and reference (or, when no reservation holds them, just the claimed nights), so staff never see a database error. Only a violation of the (`unit_id`, `night`) index means this; the reservation's own unique index on its Reference can also be violated, and that case is retried with a new Reference instead. The ordinary pre-check stays for the friendly message in the non-racing case; it is not the guarantee.
- Nights are inserted in ascending order, and the transaction is retried on deadlock, so two overlapping writers on MySQL cannot deadlock each other into an error.

## Nights without a reservation

An extension may claim a night for a purpose of its own. It does so with a row in the same table that has no `reservation_id`, because one unique index can only guard one table: a claim and a reservation then refuse each other, whichever writes first. Lodgekit ships the column as not null and writes only rows of reservations, so the extension alters the table itself, and without one nothing changes.

- A claimed night is taken. The unit is not free on it, whether the question is availability, a reservation create or edit, Reopen, Undo check-out or an early check-in, and the refusal names the nights.
- It does not count towards **Occupancy**, which is about reservations. The unit stays on sale and in the denominator.
- A unit with any claimed night cannot be deleted; the panel says why before the foreign key refuses.
- A query looking for a conflicting reservation has to leave these rows out explicitly. Otherwise a claim can be read in place of a real conflict, and `reservation_id != ?` drops them without saying so.

## Spike results

A throwaway spike ran the write path above (reservation row plus ascending night inserts in one `DB::transaction` with up to 5 attempts, `UniqueConstraintViolationException` caught outside it). Each round launched 2 to 8 separate PHP processes, each with its own connection, released by a shared start barrier. Scenarios: two overlapping stays, back-to-back stays, eight identical stays, chains of partially overlapping stays, six long overlapping stays. After each round it checked that no two winners overlap, every loser lost to a real committed overlap (no false refusals), reservation rows equal winners, and night rows equal the winners' nights with no duplicates.

- **MySQL 8.4 (InnoDB), 500 rounds:** zero violations, zero surfaced errors. A control run without the unique index let both contenders win in 30 of 30 rounds, so the race is real and the index is what stops it. Three deadlocks occurred (six overlapping stays) and were absorbed by the transaction retry, so the retry is required, not optional.
- **File-based SQLite 3.46 (WAL, `busy_timeout` 5000, deferred transactions), 150 rounds:** zero violations, zero surfaced errors, zero retries. No `SQLITE_BUSY` was seen at this contention level.
- **Not yet run:** Postgres and MariaDB. The Postgres-specific claim above (the transaction is aborted after a violation) is documented behaviour, not measured here. Issue 07 runs the concurrency test on all three engines in CI, as separate processes with separate connections against a file-based SQLite database; in-memory SQLite cannot share a connection between processes.
- A reservation action is judged on the stored row, read again under a lock inside the transaction, not on the model the caller holds, which may be stale.
- A test simulates a lost race by replacing the availability service with one whose answers are stale, so that only the unique index can refuse the write.
