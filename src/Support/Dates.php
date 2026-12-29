<?php

declare(strict_types=1);

namespace Lodgekit\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * How dates read in the panel and in refusals. The month is a word, as 01/05 is January to one reader and May to
 * another.
 *
 * @internal
 */
final class Dates
{
    public static function date(CarbonInterface $date): string
    {
        return self::write($date, 'D MMM YYYY');
    }

    public static function dateTime(CarbonInterface $date): string
    {
        return self::write($date, 'D MMM YYYY, LT');
    }

    /**
     * Nights in a row are written as one range, from the first night to the last.
     *
     * @param  list<string>  $nights  `Y-m-d`, ascending
     */
    public static function nights(array $nights): string
    {
        /** @var list<array{CarbonImmutable, CarbonImmutable}> $runs */
        $runs = [];

        foreach ($nights as $night) {
            $date = CarbonImmutable::parse($night);
            $last = count($runs) - 1;

            if ($last >= 0 && $runs[$last][1]->addDay()->isSameDay($date)) {
                $runs[$last][1] = $date;
            } else {
                $runs[] = [$date, $date];
            }
        }

        return implode(', ', array_map(
            fn (array $run): string => $run[0]->isSameDay($run[1])
                ? self::date($run[0])
                : self::date($run[0]) . ' – ' . self::date($run[1]),
            $runs,
        ));
    }

    private static function write(CarbonInterface $date, string $format): string
    {
        // A copy, as setting the locale of a mutable date would change the caller's
        return $date->avoidMutation()->locale(app()->getLocale())->isoFormat($format);
    }
}
