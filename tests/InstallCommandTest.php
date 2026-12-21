<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

use function Pest\Laravel\artisan;

beforeEach(function () {
    // Let the lazy database refresh of the shared test database run first, then leave that database alone:
    // these tests create and drop tables, which a rollback would not undo.
    DB::select('select 1');
    $this->originalConnection = DB::getDefaultConnection();

    // The host is a separate, empty in-memory database: none of the Lodgekit tables exist yet.
    config(['database.connections.host' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]]);
    DB::setDefaultConnection('host');
});

afterEach(function () {
    // The test case's teardown rolls back on the default connection: give it the shared one again.
    DB::setDefaultConnection($this->originalConnection);
});

/**
 * Runs `lodgekit:install` and returns its exit code and output. Only for a run that stops on a conflict: a
 * run that goes on asks whether to run the migrations, which needs the prompt-aware `artisan()` helper.
 *
 * @return array{int, string}
 */
function install(): array
{
    $exitCode = Artisan::call('lodgekit:install', ['--no-interaction' => true]);

    return [$exitCode, Artisan::output()];
}

it('refuses to install when the host already has a table Lodgekit would create, and publishes nothing', function () {
    Schema::create('guests', function ($table) {
        $table->id();
    });
    Schema::create('reservations', function ($table) {
        $table->id();
    });

    [$exitCode, $output] = install();

    expect($exitCode)->not->toBe(0)
        ->and($output)->toContain('guests')->toContain('reservations')
        ->and(glob(database_path('migrations/*.php')))->toBeEmpty()
        ->and(file_exists(config_path('lodgekit.php')))->toBeFalse();
});

it('refuses to install when a host migration has the same file name as one of Lodgekit\'s, instead of skipping it silently', function () {
    $hostMigration = database_path('migrations/2026_01_01_000000_create_guests_table.php');
    file_put_contents($hostMigration, "<?php\n// the host's own guests table\n");

    [$exitCode, $output] = install();

    expect($exitCode)->not->toBe(0)
        ->and($output)->toContain('guests')->toContain('2026_01_01_000000_create_guests_table.php')
        ->and(glob(database_path('migrations/*.php')))->toBe([$hostMigration])
        ->and(file_exists(config_path('lodgekit.php')))->toBeFalse();
});

it('publishes the config and all seven migrations on a clean host, and says so', function () {
    artisan('lodgekit:install')
        ->expectsOutputToContain('Published config/lodgekit.php')
        ->expectsOutputToContain('create_guests_table.php')
        ->expectsConfirmation('Would you like to run the migrations now?', 'no')
        ->expectsConfirmation('Would you like to star our repo on GitHub?', 'no')
        ->assertSuccessful();

    expect(file_exists(config_path('lodgekit.php')))->toBeTrue()
        ->and(glob(database_path('migrations/*.php')))->toHaveCount(7);
});

it('does not treat its own published migrations as a conflict on a repeated install, and reports what it skipped', function () {
    artisan('lodgekit:install')
        ->expectsConfirmation('Would you like to run the migrations now?', 'no')
        ->expectsConfirmation('Would you like to star our repo on GitHub?', 'no')
        ->assertSuccessful();

    // The host runs the migrations it published: the Lodgekit tables now exist.
    Artisan::call('migrate:fresh', ['--path' => database_path('migrations'), '--realpath' => true]);

    $migrations = glob(database_path('migrations/*.php'));
    file_put_contents(config_path('lodgekit.php'), file_get_contents(config_path('lodgekit.php')) . "\n// edited by the host\n");

    artisan('lodgekit:install')
        ->expectsOutputToContain('Skipped config/lodgekit.php (already exists)')
        ->expectsOutputToContain('Skipped database/migrations/' . basename($migrations[0]) . ' (already exists)')
        ->expectsConfirmation('Would you like to run the migrations now?', 'no')
        ->expectsConfirmation('Would you like to star our repo on GitHub?', 'no')
        ->assertSuccessful();

    expect(glob(database_path('migrations/*.php')))->toBe($migrations)
        ->and(file_get_contents(config_path('lodgekit.php')))->toContain('// edited by the host');
});

it('still publishes when the database cannot be reached yet, and says it could not check the tables', function () {
    config(['database.connections.host' => ['driver' => 'sqlite', 'database' => '/nonexistent/host.sqlite', 'prefix' => '']]);
    DB::purge('host');

    artisan('lodgekit:install')
        ->expectsOutputToContain('Could not check the database for existing tables')
        ->expectsOutputToContain('Published config/lodgekit.php')
        ->expectsConfirmation('Would you like to run the migrations now?', 'no')
        ->expectsConfirmation('Would you like to star our repo on GitHub?', 'no')
        ->assertSuccessful();

    expect(glob(database_path('migrations/*.php')))->toHaveCount(7);
});

it('refuses a repeated install when Lodgekit\'s migration is published but has not run and the host already has that table', function () {
    artisan('lodgekit:install')
        ->expectsConfirmation('Would you like to run the migrations now?', 'no')
        ->expectsConfirmation('Would you like to star our repo on GitHub?', 'no')
        ->assertSuccessful();

    // A table of the host's own, made by hand or restored from a dump, now sits where Lodgekit's will go.
    Schema::create('guests', function ($table) {
        $table->id();
    });

    [$exitCode, $output] = install();

    expect($exitCode)->not->toBe(0)
        ->and($output)->toContain('guests')->toContain('has not run');
});

it('refuses when a host migration with a different file name has already created one of the tables', function () {
    file_put_contents(database_path('migrations/2026_01_01_000000_create_guest_registry_table.php'), <<<'PHP'
        <?php

        use Illuminate\Database\Migrations\Migration;
        use Illuminate\Support\Facades\Schema;

        return new class extends Migration
        {
            public function up(): void
            {
                Schema::create('guests', fn ($table) => $table->id());
            }
        };
        PHP);
    Artisan::call('migrate', ['--path' => database_path('migrations'), '--realpath' => true]);

    [$exitCode, $output] = install();

    expect($exitCode)->not->toBe(0)
        ->and($output)->toContain('guests')->toContain('already exists in the database')
        ->and(file_exists(config_path('lodgekit.php')))->toBeFalse();
});

it('does not take a host migration for Lodgekit\'s because it mentions the package name, and explains how to mark an old Lodgekit file', function () {
    file_put_contents(
        database_path('migrations/2026_01_01_000000_create_guests_table.php'),
        "<?php\n// copied from the notes on mantr88/lodgekit\n",
    );

    [$exitCode, $output] = install();

    expect($exitCode)->not->toBe(0)
        ->and($output)->toContain('2026_01_01_000000_create_guests_table.php')
        ->and($output)->toContain('// Published by mantr88/lodgekit.');
});

it('does not treat its own published migrations as a conflict on a repeated install before they have run', function () {
    foreach ([1, 2] as $run) {
        artisan('lodgekit:install')
            ->expectsConfirmation('Would you like to run the migrations now?', 'no')
            ->expectsConfirmation('Would you like to star our repo on GitHub?', 'no')
            ->assertSuccessful();
    }

    expect(glob(database_path('migrations/*.php')))->toHaveCount(7);
});
