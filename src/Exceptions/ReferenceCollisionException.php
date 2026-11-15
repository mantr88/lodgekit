<?php

declare(strict_types=1);

namespace Lodgekit\Exceptions;

use RuntimeException;

/**
 * Thrown internally when a reservation reference collision occurs during save.
 */
class ReferenceCollisionException extends RuntimeException {}
