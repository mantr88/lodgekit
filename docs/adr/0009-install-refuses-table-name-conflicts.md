# `lodgekit:install` refuses to publish over a table the app already owns

Lodgekit creates its tables unprefixed, and a host may already own `guests` or `reservations`. Spatie's publisher silently skips a migration when the app holds a file with the same `create_<table>_table.php` suffix, so the clash would surface only later, as a half-migrated database or as runtime errors. The command checks first, names the conflicting tables, publishes nothing, and otherwise reports what it published and what it skipped.

## Consequences

- Every package migration carries the `// Published by mantr88/lodgekit.` line. A published copy is told from a host file of the same name by that whole line; a file that only mentions the package does not count. A table is not a conflict when Lodgekit's own published migration for it has run.
- The database check is advisory: a fresh app may have no database yet, and the install must still publish then.
- The check lives in the install command only. A host that publishes with `vendor:publish` bypasses it, so the README lists the table names that must be free.
- The publishing report hooks Spatie's `processPublishes()`, called from laravel-package-tools 1.92.1. That is the version floor in `composer.json`, and `#[Override]` turns a missing parent method into an error instead of a silent no-op.
