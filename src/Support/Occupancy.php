<?php

declare(strict_types=1);

namespace Lodgekit\Support;

/**
 * Occupancy of a night (GLOSSARY.md): how many of the units not withdrawn are occupied by a reservation.
 */
final readonly class Occupancy
{
    public function __construct(
        public int $occupied,
        public int $sellable,
    ) {}

    /**
     * The share of units occupied, rounded to a whole percent; null when no unit is on sale, as there is nothing to share.
     */
    public function percentage(): ?int
    {
        if ($this->sellable === 0) {
            return null;
        }

        return (int) round($this->occupied / $this->sellable * 100);
    }
}
