<?php

namespace Lodgekit\Tests;

use BladeUI\Heroicons\BladeHeroiconsServiceProvider;
use BladeUI\Icons\BladeIconsServiceProvider;
use Filament\Actions\ActionsServiceProvider;
use Filament\FilamentServiceProvider;
use Filament\Forms\FormsServiceProvider;
use Filament\Infolists\InfolistsServiceProvider;
use Filament\Notifications\NotificationsServiceProvider;
use Filament\Schemas\SchemasServiceProvider;
use Filament\Support\SupportServiceProvider;
use Filament\Tables\TablesServiceProvider;
use Filament\Widgets\WidgetsServiceProvider;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Livewire\LivewireServiceProvider;
use Lodgekit\LodgekitServiceProvider;
use Lodgekit\Tests\Support\AdminPanelProvider;
use Lodgekit\Tests\Support\OrderedMigrations;
use Orchestra\Testbench\Concerns\WithWorkbench;
use Orchestra\Testbench\TestCase as Orchestra;
use RyanChandler\BladeCaptureDirective\BladeCaptureDirectiveServiceProvider;

use function Orchestra\Testbench\load_migration_paths;

class TestCase extends Orchestra
{
    use LazilyRefreshDatabase;
    use WithWorkbench;

    /**
     * A throwaway host app directory with its own config and database paths, so that publishing
     * (`lodgekit:install`) writes where the test owns the files.
     */
    protected string $hostPath;

    protected function setUp(): void
    {
        parent::setUp();

        Factory::guessFactoryNamesUsing(
            fn (string $modelName) => 'Lodgekit\\Database\\Factories\\' . class_basename($modelName) . 'Factory'
        );
    }

    protected function getPackageProviders($app)
    {
        $providers = [
            ActionsServiceProvider::class,
            BladeCaptureDirectiveServiceProvider::class,
            BladeHeroiconsServiceProvider::class,
            BladeIconsServiceProvider::class,
            FilamentServiceProvider::class,
            FormsServiceProvider::class,
            InfolistsServiceProvider::class,
            LivewireServiceProvider::class,
            NotificationsServiceProvider::class,
            SchemasServiceProvider::class,
            SupportServiceProvider::class,
            TablesServiceProvider::class,
            WidgetsServiceProvider::class,
            LodgekitServiceProvider::class,
            AdminPanelProvider::class,
        ];

        sort($providers);

        return $providers;
    }

    public function getEnvironmentSetUp($app): void
    {
        // In-memory SQLite by default; CI and local runs pick MySQL or Postgres
        // with DB_CONNECTION=mysql|pgsql (host, credentials via DB_* variables).
        $app['config']->set('database.default', env('DB_CONNECTION') ?: 'testing');
        $app['config']->set('database.connections.testing.foreign_key_constraints', true);
        $app['config']->set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));

        // Set before the service provider boots: it registers the publish destinations then.
        $this->hostPath = sys_get_temp_dir() . '/lodgekit_host_' . bin2hex(random_bytes(6));

        $files = new Filesystem;
        $files->ensureDirectoryExists($this->hostPath . '/config');
        $files->ensureDirectoryExists($this->hostPath . '/database/migrations');

        $app->useConfigPath($this->hostPath . '/config');
        $app->useDatabasePath($this->hostPath . '/database');
    }

    protected function tearDown(): void
    {
        (new Filesystem)->deleteDirectory($this->hostPath);

        parent::tearDown();
    }

    protected function defineDatabaseMigrations(): void
    {
        // Register the path instead of calling loadMigrationsFrom(): next to
        // LazilyRefreshDatabase that makes Testbench re-run migrate:fresh on every
        // test, which deadlocks on MySQL while the previous test still holds locks.
        load_migration_paths($this->app, OrderedMigrations::path());
    }
}
