# The database, not only the application, refuses a second property

The free edition holds exactly one property. Its primary key can only be 1: the column is a plain `unsignedTinyInteger` primary key with a CHECK constraint, so any second row fails on every engine whatever code writes it. SQLite cannot add a CHECK constraint to an existing table, so the migration uses triggers there.

## Consequences

- The property comes into existence only through `Lodgekit::createProperty()`. Nothing is seeded or created lazily.
- The setup form deliberately offers no default time zone: `app.timezone` is usually UTC, which is almost never the property's own, and every night and "today" depends on it.
- The engines report the refusal with different messages, so tests of it cannot assert one text.
