<?php

declare(strict_types=1);

namespace Lodgekit\Exceptions;

use InvalidArgumentException;
use Lodgekit\ModelMap;

class UnknownModel extends InvalidArgumentException
{
    public static function forKey(string $key): self
    {
        return new self("Lodgekit has no model called [{$key}]. Known models: " . implode(', ', ModelMap::keys()) . '.');
    }
}
