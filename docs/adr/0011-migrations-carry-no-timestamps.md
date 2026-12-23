# Package migrations carry no timestamps

Spatie's package tools stamp the migrations when they are published, in the order of `LodgekitServiceProvider::getMigrations()`. Laravel's migrator sorts a bare directory by file name instead, which creates the tables out of foreign-key order. SQLite does not mind; MySQL and Postgres refuse.

## Consequences

- Tests migrate from a generated copy in the published order (`Tests\Support\OrderedMigrations`), never from `database/migrations` directly.
- The test case registers that path with `load_migration_paths()` instead of `loadMigrationsFrom()`: next to `LazilyRefreshDatabase` the latter makes Testbench re-run `migrate:fresh` on every test, which deadlocks on MySQL while the previous test still holds locks.
- The publish destinations are registered when the service provider boots, so a test that publishes sets its host path before that.
