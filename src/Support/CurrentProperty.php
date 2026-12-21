<?php

declare(strict_types=1);

namespace Lodgekit\Support;

use Lodgekit\ModelMap;
use Lodgekit\Models\Property;

/**
 * Holds the property for the length of one request, queue job or console command, so that a page with many
 * rows reads it once, not once per money cell (ADR-0005).
 *
 * Registered as a scoped binding: Octane drops it between requests and the queue worker between jobs, so a
 * long-lived process never keeps a stale property. The Property model forgets it when it is saved or deleted.
 *
 * @internal Read the property through the Lodgekit facade of the package, not from here.
 */
final class CurrentProperty
{
    private ?Property $property = null;

    /**
     * A copy, so that a caller who edits the model it got cannot change what the next caller reads.
     * A missing property is never remembered: it comes into existence through Lodgekit::createProperty().
     */
    public function get(): ?Property
    {
        $model = ModelMap::resolve('property');

        if (! $this->property instanceof Property || $model !== $this->property::class) {
            /** @var Property|null $found */
            $found = $model::query()->first();

            $this->property = $found;
        }

        return $this->property === null ? null : clone $this->property;
    }

    public function forget(): void
    {
        $this->property = null;
    }
}
