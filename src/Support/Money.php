<?php

declare(strict_types=1);

namespace Lodgekit\Support;

use Illuminate\Support\Number;
use Lodgekit\Lodgekit;
use NumberFormatter;
use Stringable;

/**
 * Value object and helper for storing money as integer minor units in the property's currency (ADR-0004).
 */
final readonly class Money implements Stringable
{
    public function __construct(
        public int $minorUnits,
        public string $currency,
    ) {}

    public static function of(int $minorUnits, ?string $currency = null): self
    {
        return new self($minorUnits, self::resolveCurrency($currency));
    }

    public static function fromDisplay(float | int | string $displayValue, ?string $currency = null): self
    {
        $currency = self::resolveCurrency($currency);

        return new self(self::toMinor($displayValue, $currency), $currency);
    }

    public static function fractionDigits(?string $currency = null): int
    {
        $currency = self::resolveCurrency($currency);

        $formatter = new NumberFormatter('en@currency=' . $currency, NumberFormatter::CURRENCY);
        $digits = $formatter->getAttribute(NumberFormatter::FRACTION_DIGITS);

        return max(0, $digits);
    }

    public static function subunitMultiplier(?string $currency = null): int
    {
        return 10 ** self::fractionDigits($currency);
    }

    public static function toDisplay(int $minorUnits, ?string $currency = null): string
    {
        $currency = self::resolveCurrency($currency);
        $digits = self::fractionDigits($currency);

        if ($digits === 0) {
            return (string) $minorUnits;
        }

        $multiplier = 10 ** $digits;

        return number_format($minorUnits / $multiplier, $digits, '.', '');
    }

    public static function toMinor(float | int | string $displayValue, ?string $currency = null): int
    {
        $currency = self::resolveCurrency($currency);
        $multiplier = self::subunitMultiplier($currency);

        return (int) round(((float) $displayValue) * $multiplier);
    }

    public static function format(int $minorUnits, ?string $currency = null, ?string $locale = null): string
    {
        $currency = self::resolveCurrency($currency);
        $digits = self::fractionDigits($currency);
        $amount = $minorUnits / (10 ** $digits);

        return (string) Number::currency(
            $amount,
            in: $currency,
            locale: $locale ?? app()->getLocale(),
            precision: $digits,
        );
    }

    public function display(): string
    {
        return self::toDisplay($this->minorUnits, $this->currency);
    }

    public function formatted(?string $locale = null): string
    {
        return self::format($this->minorUnits, $this->currency, $locale);
    }

    public function __toString(): string
    {
        return $this->formatted();
    }

    private static function resolveCurrency(?string $currency): string
    {
        return $currency ?? Lodgekit::property()->currency;
    }
}
