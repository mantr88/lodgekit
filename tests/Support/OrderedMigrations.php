<?php

declare(strict_types=1);

namespace Lodgekit\Tests\Support;

use Lodgekit\LodgekitServiceProvider;
use ReflectionMethod;

/**
 * The package migrations carry no timestamps: Spatie's package tools stamp them
 * in the order of LodgekitServiceProvider::getMigrations() when they are
 * published. Laravel's migrator sorts a bare directory by file name instead,
 * which creates tables out of foreign-key order. SQLite does not mind; MySQL and
 * Postgres refuse. This helper gives tests the published order.
 */
final class OrderedMigrations
{
    private static ?string $path = null;

    /**
     * A directory holding the package migrations, prefixed so that they sort in
     * the order the service provider declares them.
     */
    public static function path(): string
    {
        if (self::$path !== null) {
            return self::$path;
        }

        $provider = app()->getProvider(LodgekitServiceProvider::class);

        /** @var array<int, string> $names */
        $names = (new ReflectionMethod($provider, 'getMigrations'))->invoke($provider);

        $directory = sys_get_temp_dir() . '/lodgekit_migrations_' . bin2hex(random_bytes(6));
        mkdir($directory);

        foreach ($names as $index => $name) {
            copy(
                __DIR__ . "/../../database/migrations/{$name}.php",
                sprintf('%s/2026_01_01_%06d_%s.php', $directory, $index + 1, $name),
            );
        }

        register_shutdown_function(static function () use ($directory): void {
            array_map(unlink(...), glob($directory . '/*.php') ?: []);
            @rmdir($directory);
        });

        return self::$path = $directory;
    }
}
