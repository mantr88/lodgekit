<?php

declare(strict_types=1);

namespace Lodgekit\Exceptions;

use InvalidArgumentException;

class InvalidModelReplacement extends InvalidArgumentException
{
    public static function forKey(string $key, string $replacement, string $default): self
    {
        return new self(
            "The class [{$replacement}] configured as the Lodgekit [{$key}] model must extend {$default}, "
            . 'so that the domain rules it carries keep applying. Fix `lodgekit.models.' . $key . '` in config/lodgekit.php.'
        );
    }
}
