<?php

declare(strict_types=1);

namespace Lodgekit\Console;

use Illuminate\Support\Facades\Schema;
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
 * `migrate` itself bypasses it (the README tells it to keep the seven table names free).
 */
final class InstallCommand extends BaseInstallCommand
{
    /**
     * Marks a migration file as Lodgekit's own: it is in every package migration, so a published copy can be
     * told from a host file that merely has the same name.
     */
    public const string MIGRATION_MARKER = 'mantr88/lodgekit';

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
     */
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
     * A table is not a conflict when the app holds Lodgekit's own published migration for it (a repeated install).
     *
     * @return array<string, string>
     */
    private function conflicts(): array
    {
        $conflicts = [];
        $databaseReachable = true;

        foreach ($this->tables() as $name => $table) {
            $files = $this->migrationFiles($name);
            $foreign = array_values(array_filter($files, fn (string $file): bool => ! $this->isLodgekitMigration($file)));

            if ($foreign !== []) {
                $conflicts[$table] = "the migration {$this->label($foreign[0])} has the same name as Lodgekit's and would stop it from being published";
            } elseif ($files === [] && $databaseReachable) {
                try {
                    if (Schema::hasTable($table)) {
                        $conflicts[$table] = 'the table already exists in the database';
                    }
                } catch (Throwable $exception) {
                    // A fresh app may have no database yet: the check is advisory, publishing must still work.
                    $databaseReachable = false;

                    $this->components->warn('Could not check the database for existing tables (' . $exception::class . '). Make sure Lodgekit\'s table names are free before you migrate.');
                }
            }
        }

        return $conflicts;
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
     * Migration files in the app that end in `<name>.php`: the files Spatie's publisher would treat as the
     * published copy of that migration.
     *
     * @return array<int, string>
     */
    private function migrationFiles(string $name): array
    {
        $files = glob(database_path('migrations/*.php')) ?: [];

        return array_values(array_filter($files, fn (string $file): bool => str_ends_with(basename($file), $name . '.php')));
    }

    private function isLodgekitMigration(string $file): bool
    {
        return str_contains((string) file_get_contents($file), self::MIGRATION_MARKER);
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

        foreach (array_keys($this->tables()) as $name) {
            array_push($files, ...$this->migrationFiles($name));
        }

        return $files;
    }

    private function label(string $path): string
    {
        $directory = str_starts_with($path, config_path()) ? 'config' : 'database/migrations';

        return $directory . '/' . basename($path);
    }
}
