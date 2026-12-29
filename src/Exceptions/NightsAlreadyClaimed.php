<?php

declare(strict_types=1);

namespace Lodgekit\Exceptions;

use RuntimeException;

/**
 * Thrown internally when one of the nights being claimed is already taken: by another reservation or, where an
 * extension allows it, without a reservation (ADR-0003). It sets this apart from any other unique violation
 * inside the same transaction, such as one in an extension's table.
 */
class NightsAlreadyClaimed extends RuntimeException {}
