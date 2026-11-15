<?php

declare(strict_types=1);

namespace Lodgekit\Support;

use DateTimeZone;

final class TimeZones
{
    /**
     * @return array<string, string> identifier => identifier
     */
    public static function options(): array
    {
        $identifiers = DateTimeZone::listIdentifiers();

        return array_combine($identifiers, $identifiers);
    }
}
