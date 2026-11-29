<?php

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;
use Lodgekit\Tests\Support\OrderedMigrations;

it('ensures exactly one of two simultaneous overlapping attempts succeeds', function () {
    if (! function_exists('pcntl_fork')) {
        $this->markTestSkipped('pcntl_fork is not available in this environment.');
    }

    $defaultConnection = config('database.default');
    $driver = config("database.connections.{$defaultConnection}.driver");
    $tempDbFile = null;

    if ($driver === 'sqlite') {
        $tempDbFile = tempnam(sys_get_temp_dir(), 'lodgekit_conc_') . '.sqlite';
        touch($tempDbFile);

        config()->set('database.connections.concurrency_test', [
            'driver' => 'sqlite',
            'database' => $tempDbFile,
            'prefix' => '',
            'foreign_key_constraints' => true,
            'busy_timeout' => 5000,
            'journal_mode' => 'wal',
        ]);
    } else {
        /** @var array<string, mixed> $baseConfig */
        $baseConfig = config("database.connections.{$defaultConnection}");
        config()->set('database.connections.concurrency_test', $baseConfig);
    }

    config()->set('database.default', 'concurrency_test');

    DB::purge('concurrency_test');
    DB::purge($defaultConnection);
    DB::reconnect('concurrency_test');

    Artisan::call('migrate', [
        '--database' => 'concurrency_test',
        '--path' => OrderedMigrations::path(),
        '--realpath' => true,
    ]);

    try {
        Lodgekit::createProperty([
            'name' => 'Villa Rosa',
            'timezone' => 'Europe/Kyiv',
            'currency' => 'UAH',
            'check_in_hour' => 14,
            'check_out_hour' => 12,
        ]);

        $roomType = RoomType::factory()->create([
            'max_adults' => 2,
            'max_occupancy' => 4,
            'base_price' => 100000,
        ]);
        $unit = Unit::factory()->create(['room_type_id' => $roomType->id]);
        $guest1 = Guest::factory()->create();
        $guest2 = Guest::factory()->create();

        // Disconnect DB before fork so parent and children do not share connection handle
        DB::disconnect();

        $file1 = tempnam(sys_get_temp_dir(), 'conc_res_1_');
        $file2 = tempnam(sys_get_temp_dir(), 'conc_res_2_');
        $barrier = tempnam(sys_get_temp_dir(), 'conc_barrier_');
        if (file_exists($barrier)) {
            unlink($barrier);
        }

        $pid1 = pcntl_fork();
        if ($pid1 === -1) {
            $this->fail('Could not fork child 1');
        }

        if ($pid1 === 0) {
            // Child 1
            DB::purge();
            DB::reconnect();

            while (! file_exists($barrier)) {
                usleep(100);
            }

            try {
                Lodgekit::createReservation([
                    'unit_id' => $unit->id,
                    'guest_id' => $guest1->id,
                    'arrival_date' => '2026-06-10',
                    'departure_date' => '2026-06-15',
                ]);
                file_put_contents($file1, 'SUCCESS');
            } catch (ValidationException) {
                file_put_contents($file1, 'REFUSED');
            } catch (Throwable $e) {
                file_put_contents($file1, 'ERROR: ' . $e->getMessage());
            }

            if (function_exists('posix_kill')) {
                posix_kill(getmypid(), SIGKILL);
            }

            exit(0);
        }

        $pid2 = pcntl_fork();
        if ($pid2 === -1) {
            $this->fail('Could not fork child 2');
        }

        if ($pid2 === 0) {
            // Child 2
            DB::purge();
            DB::reconnect();

            while (! file_exists($barrier)) {
                usleep(100);
            }

            try {
                Lodgekit::createReservation([
                    'unit_id' => $unit->id,
                    'guest_id' => $guest2->id,
                    'arrival_date' => '2026-06-12',
                    'departure_date' => '2026-06-17', // Overlaps June 12-15
                ]);
                file_put_contents($file2, 'SUCCESS');
            } catch (ValidationException) {
                file_put_contents($file2, 'REFUSED');
            } catch (Throwable $e) {
                file_put_contents($file2, 'ERROR: ' . $e->getMessage());
            }

            if (function_exists('posix_kill')) {
                posix_kill(getmypid(), SIGKILL);
            }

            exit(0);
        }

        // Parent releases both children
        usleep(10000); // 10ms
        touch($barrier);

        pcntl_waitpid($pid1, $status1);
        pcntl_waitpid($pid2, $status2);

        $result1 = file_exists($file1) ? (string) file_get_contents($file1) : '';
        $result2 = file_exists($file2) ? (string) file_get_contents($file2) : '';

        if (file_exists($file1)) {
            unlink($file1);
        }
        if (file_exists($file2)) {
            unlink($file2);
        }
        if (file_exists($barrier)) {
            unlink($barrier);
        }

        expect([$result1, $result2])->toEqualCanonicalizing(['SUCCESS', 'REFUSED']);

        // Verify in database: exactly 1 reservation exists and its nights are intact
        DB::purge();
        DB::reconnect();

        $reservations = Reservation::query()->get();
        expect($reservations)->toHaveCount(1);

        $winner = $reservations->first();
        expect($winner)->not->toBeNull();

        $nights = ReservationNight::query()
            ->where('reservation_id', $winner->id)
            ->get();

        expect($nights)->toHaveCount($winner->nights)
            ->and(ReservationNight::count())->toBe($winner->nights);
    } finally {
        if ($tempDbFile !== null) {
            config()->set('database.default', $defaultConnection);
            DB::purge('concurrency_test');
            DB::reconnect($defaultConnection);
            if (file_exists($tempDbFile)) {
                unlink($tempDbFile);
            }
            if (file_exists($tempDbFile . '-wal')) {
                unlink($tempDbFile . '-wal');
            }
            if (file_exists($tempDbFile . '-shm')) {
                unlink($tempDbFile . '-shm');
            }
        } else {
            try {
                DB::table('reservation_nights')->delete();
                DB::table('reservations')->delete();
                DB::table('units')->delete();
                DB::table('room_types')->delete();
                DB::table('guests')->delete();
                DB::table('properties')->delete();
            } catch (Throwable) {
            }

            config()->set('database.default', $defaultConnection);
            DB::purge('concurrency_test');
            DB::reconnect($defaultConnection);
        }
    }
})->group('concurrency', 'db-sensitive');
