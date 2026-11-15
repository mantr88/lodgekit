<?php

declare(strict_types=1);

namespace Lodgekit\Exceptions;

use RuntimeException;
use Throwable;

class ReferenceUnavailable extends RuntimeException
{
    public static function afterAttempts(int $attempts, ?Throwable $previous = null): self
    {
        return new self(
            "Failed to generate a unique reservation reference after {$attempts} attempts.",
            0,
            $previous
        );
    }
}
