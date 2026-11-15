<?php

declare(strict_types=1);

namespace Lodgekit\Exceptions;

use LogicException;

class PropertyAlreadyConfigured extends LogicException
{
    public static function make(): self
    {
        return new self('The Lodgekit property already exists; the free edition holds exactly one property.');
    }
}
