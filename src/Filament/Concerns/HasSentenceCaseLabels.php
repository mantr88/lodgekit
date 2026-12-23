<?php

declare(strict_types=1);

namespace Lodgekit\Filament\Concerns;

use Illuminate\Support\Str;

/**
 * For resources whose model labels are written in lower case, because Filament puts them inside phrases ("New :label").
 *
 * Filament capitalises every word where it wants a title. English sentence case and Ukrainian do not: a singular
 * label there still follows a verb ("Create room type"), and a plural one stands alone ("Room types")
 * (ADR-0013).
 */
trait HasSentenceCaseLabels
{
    public static function getTitleCaseModelLabel(): string
    {
        return static::getModelLabel();
    }

    public static function getTitleCasePluralModelLabel(): string
    {
        return Str::ucfirst(static::getPluralModelLabel());
    }
}
