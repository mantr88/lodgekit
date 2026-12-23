<?php

declare(strict_types=1);

namespace Lodgekit\Console;

use Illuminate\Support\Facades\Schema;
use Override;
use Spatie\LaravelPackageTools\Commands\InstallCommand as BaseInstallCommand;
use Throwable;

/**
 * `lodgekit:install`: publishes the config and the migrations, and offers to run them.
 *
 * On top of Spatie's install command it protects the host app from a table-name clash. Lodgekit creates its
 * tables unprefixed, and a host may already own `guests` or `reservations`. Spatie's publisher skips a
 * migration silently when the app holds a file with the same `create_<table>_table.php` suffix, so without
 * this check the clash surfaces only later, as a half-migrated database or as errors at runtime. The command
 * stops before publishing anything, naming the tables, and reports what it published and what it skipped.
 *
 * The check lives in the install command only: a host that publishes with `vendor:publish` and runs
 * `migrate` itself bypasses it (the README tells it to keep the seven table names free). See ADR-0009.
 */
final class InstallCommand extends BaseInstallCommand
{
    /**
     * The line that marks a migration file as Lodgekit's own. It sits under `<?php` in every package migration,
     * so a published copy can be told from a host file that merely has the same name. The whole line must match:
     * a host file that only mentions the package does not count.
     */
    public const string MIGRATION_MARKER = '// Published by mantr88/lodgekit.';

    public function handle(): int
    {
        $conflicts = $this->conflicts();

        if ($conflicts !== []) {
            $this->components->error('Lodgekit was not installed: the app already has what Lodgekit would create. Nothing was published.');

            foreach ($conflicts as $table => $reason) {
                $this->line("  - <comment>{$table}</comment>: {$reason}");
            }

            $this->newLine();
            $this->line('Lodgekit needs these table names free: ' . implode(', ', $this->tables()) . '.');
            $this->line('Rename or drop the tables above (or the migration files that create them), then run the command again.');

            return self::FAILURE;
        }

        parent::handle();

        return self::SUCCESS;
    }

    /**
     * Publishes as Spatie's command does, then says which files are new and which were already there.
     *
     * Spatie's command calls this hook from laravel-package-tools 1.92.1 on, hence the version floor in
     * composer.json; `#[Override]` turns a missing parent method into an error instead of a silent no-op.
     */
    #[Override]
    protected function processPublishes(): static
    {
        $before = $this->existingFiles();

        parent::processPublishes();

        foreach ($this->existingFiles() as $path) {
            if (in_array($path, $before, true)) {
                $this->line("  <comment>Skipped</comment> {$this->label($path)} (already exists)");
            } else {
                $this->line("  <info>Published</info> {$this->label($path)}");
            }
        }

        return $this;
    }

    /**
     * Tables Lodgekit would create that the app already has, with the reason for each.
     *
     * A table is not a conflict when the app holds Lodgekit's own published migration for it and that migration
     * has run (a repeated install, or a host that migrated what it published).
     *
     * @return array<string, string>
     */
    private function conflicts(): array
    {
        $conflicts = [];
        $needsDatabaseCheck = [];

        foreach ($this->tables() as $migrationName => $table) {
            $files = $this->migrationFiles($migrationName);
            $foreign = array_values(array_filter($files, fn (string $file): bool => ! $this->isLodgekitMigration($file)));

            if ($foreign !== []) {
                $conflicts[$table] = "the migration {$this->label($foreign[0])} has the same name as Lodgekit's, so Lodgekit's would not be published. "
                    . 'If that file is a Lodgekit migration published by an earlier version, add the line `' . self::MIGRATION_MARKER . '` under `<?php` and run the command again';
            } else {
                $needsDatabaseCheck[$table] = $files;
            }
        }

        return $conflicts + $this->databaseConflicts($needsDatabaseCheck);
    }

    /**
     * Of the tables that raised no file conflict, those that already exist in the database without Lodgekit's
     * own migration having created them.
     *
     * The check is advisory: a fresh app may have no database yet, and the install must still publish then.
     *
     * @param  array<string, array<int, string>>  $filesByTable  Lodgekit's published migration files for each table
     * @return array<string, string>
     */
    private function databaseConflicts(array $filesByTable): array
    {
        $conflicts = [];

        try {
            $ran = $this->ranMigrations();

            foreach ($filesByTable as $table => $files) {
                if (! Schema::hasTable($table)) {
                    continue;
                }

                if ($files === []) {
                    $conflicts[$table] = 'the table already exists in the database';
                } elseif (! $this->hasRun($files, $ran)) {
                    $conflicts[$table] = 'the table already exists in the database and Lodgekit\'s migration for it has not run, so `migrate` would fail';
                }
            }
        } catch (Throwable $exception) {
            $this->components->warn('Could not check the database for existing tables (' . $exception::class . '). Make sure Lodgekit\'s table names are free before you migrate.');
        }

        return $conflicts;
    }

    /**
     * @return array<int, string>
     */
    private function ranMigrations(): array
    {
        $repository = $this->laravel->make('migration.repository');

        return $repository->repositoryExists() ? $repository->getRan() : [];
    }

    /**
     * @param  array<int, string>  $files
     * @param  array<int, string>  $ran
     */
    private function hasRun(array $files, array $ran): bool
    {
        return array_filter($files, fn (string $file): bool => in_array(basename($file, '.php'), $ran, true)) !== [];
    }

    /**
     * The tables Lodgekit creates, keyed by the name of the migration that creates each.
     *
     * @return array<string, string>
     */
    private function tables(): array
    {
        $tables = [];

        foreach ($this->package->migrationFileNames as $name) {
            $tables[$name] = (string) preg_replace('/^create_(.+)_table$/', '$1', $name);
        }

        return $tables;
    }

    /**
     * Migration files in the app that end in `<migrationName>.php`: the files Spatie's publisher would treat as
     * the published copy of that migration.
     *
     * @return array<int, string>
     */
    private function migrationFiles(string $migrationName): array
    {
        $files = glob(database_path('migrations/*.php')) ?: [];

        return array_values(array_filter($files, fn (string $file): bool => str_ends_with(basename($file), $migrationName . '.php')));
    }

    private function isLodgekitMigration(string $file): bool
    {
        return in_array(self::MIGRATION_MARKER, file($file, FILE_IGNORE_NEW_LINES) ?: [], true);
    }

    /**
     * The files the install publishes that exist in the app now: the config file and the migration files.
     *
     * @return array<int, string>
     */
    private function existingFiles(): array
    {
        $config = config_path($this->package->shortName() . '.php');
        $files = file_exists($config) ? [$config] : [];

        foreach (array_keys($this->tables()) as $migrationName) {
            array_push($files, ...$this->migrationFiles($migrationName));
        }

        return $files;
    }

    private function label(string $path): string
    {
        $directory = str_starts_with($path, config_path()) ? 'config' : 'database/migrations';

        return $directory . '/' . basename($path);
    }
}
