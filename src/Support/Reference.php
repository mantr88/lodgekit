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
     * @var (callable(): string)|null
     */
    private static $customGenerator = null;

    /**
     * Sets a custom generator callback for testing or resets it with null.
     *
     * @param  (callable(): string)|null  $generator
     */
    public static function generateUsing(?callable $generator): void
    {
        self::$customGenerator = $generator;
    }

    /**
     * Generates a random 6-character code using the allowed alphabet.
     */
    public static function generate(): string
    {
        if (self::$customGenerator !== null) {
            return (self::$customGenerator)();
        }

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
