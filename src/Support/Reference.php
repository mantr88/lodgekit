<?php

declare(strict_types=1);

namespace Lodgekit\Support;

/**
 * Generates and normalises reservation references (GLOSSARY.md).
 */
final class Reference
{
    public const string CHARACTERS = 'BCDFGHJKMNPQRSTVWXZ23456789';

    public const int LENGTH = 6;

    /**
     * Generates a random 6-character code using the allowed alphabet.
     */
    public static function generate(): string
    {
        $max = strlen(self::CHARACTERS) - 1;
        $code = '';

        for ($i = 0; $i < self::LENGTH; $i++) {
            $code .= self::CHARACTERS[random_int(0, $max)];
        }

        return $code;
    }

    /**
     * Normalises user input: uppercase, spaces and hyphens stripped.
     */
    public static function normalize(string $input): string
    {
        return strtoupper((string) preg_replace('/[\s\-]+/', '', $input));
    }
}
