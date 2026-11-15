<?php

declare(strict_types=1);

namespace Lodgekit\Support;

use ResourceBundle;

/**
 * Currency codes and names from ICU (ext-intl, which Filament already requires; ADR-0004).
 *
 * The list is every ISO 4217 code ICU knows, including historical and fund codes:
 * ICU offers no portable "currently in circulation" flag, and filtering by code prefix
 * would drop real currencies (XOF, XAF, XCD, XPF). Hosts that want a shorter list can
 * replace the property model and its validation rules (ADR-0002).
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
