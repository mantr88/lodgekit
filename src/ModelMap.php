<?php

declare(strict_types=1);

namespace Lodgekit;

use Illuminate\Database\Eloquent\Model;
use Lodgekit\Exceptions\InvalidModelReplacement;
use Lodgekit\Exceptions\UnknownModel;

/**
 * The one place that turns a Lodgekit model key into a class (ADR-0002).
 */
final class ModelMap
{
    /**
     * @var array<string, class-string<Model>>|null
     */
    private static ?array $defaults = null;

    /**
     * The packaged defaults, read from the package config file (once per process)
     * so that a host config which lists only some models still resolves the rest.
     *
     * @return array<string, class-string<Model>>
     */
    public static function defaults(): array
    {
        if (self::$defaults === null) {
            /** @var array{models: array<string, class-string<Model>>} $config */
            $config = require __DIR__ . '/../config/lodgekit.php';

            self::$defaults = $config['models'];
        }

        return self::$defaults;
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_keys(self::defaults());
    }

    /**
     * @return class-string<Model>
     */
    public static function resolve(string $key): string
    {
        $default = self::defaults()[$key] ?? throw UnknownModel::forKey($key);

        /** @var class-string<Model> $configured */
        $configured = config('lodgekit.models.' . $key, $default);

        if ($configured !== $default && ! is_a($configured, $default, true)) {
            throw InvalidModelReplacement::forKey($key, $configured, $default);
        }

        return $configured;
    }
}
