<?php

declare(strict_types=1);

namespace Lodgekit\Exceptions;

use RuntimeException;

class PropertyNotConfigured extends RuntimeException
{
    public static function make(): self
    {
        return new self(
            'The Lodgekit property is not configured. Set it up on the property settings page in the panel, '
            . 'or create it with Lodgekit::createProperty().'
        );
    }
}
