<?php

declare(strict_types=1);

namespace Lodgekit\Support;

use ResourceBundle;

/**
 * Currency codes and names from ICU (ext-intl, which Filament already requires; ADR-0004).
 */
final class Currencies
{
    /**
     * @return array<string, string> currency code => "CODE — name", in the app locale
     */
    public static function options(?string $locale = null): array
    {
        $bundle = ResourceBundle::create($locale ?? app()->getLocale(), 'ICUDATA-curr')
            ?? ResourceBundle::create('en', 'ICUDATA-curr');

        $options = [];

        foreach ($bundle->get('Currencies') ?? [] as $code => $data) {
            $options[(string) $code] = $code . ' — ' . ($data[1] ?? $code);
        }

        ksort($options);

        return $options;
    }

    /**
     * @return list<string>
     */
    public static function codes(): array
    {
        return array_keys(self::options('en'));
    }
}
