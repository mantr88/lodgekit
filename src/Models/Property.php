<?php

declare(strict_types=1);

namespace Lodgekit\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rule;
use Lodgekit\Database\Factories\PropertyFactory;
use Lodgekit\ModelMap;
use Lodgekit\Support\Currencies;
use Lodgekit\Support\CurrentProperty;

/**
 * The one lodging business of the free edition. Its primary key is always 1,
 * which is how the database refuses a second row.
 *
 * @property int $id
 * @property string $name
 * @property string|null $address
 * @property string $timezone
 * @property string $currency
 * @property int $check_in_hour
 * @property int $check_out_hour
 */
class Property extends Model
{
    /** @use HasFactory<PropertyFactory> */
    use HasFactory;

    public const SINGLETON_ID = 1;

    public $incrementing = false;

    protected $table = 'properties';

    protected $fillable = [
        'name',
        'address',
        'timezone',
        'currency',
        'check_in_hour',
        'check_out_hour',
    ];

    /**
     * @return array<string, array<int, mixed>>
     */
    public static function validationRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'timezone' => ['required', 'timezone'],
            'currency' => ['required', 'string', Rule::in(Currencies::codes())],
            'check_in_hour' => ['required', 'integer', 'between:0,23'],
            'check_out_hour' => ['required', 'integer', 'between:0,23'],
        ];
    }

    /**
     * Today as a date in the property's time zone (the start of that day).
     */
    public function today(): CarbonImmutable
    {
        return now($this->timezone)->toImmutable()->startOfDay();
    }

    /**
     * The currency cannot change once any reservation exists, in any status (ADR-0004).
     */
    public function isCurrencyLocked(): bool
    {
        /** @var class-string<Model> $reservation */
        $reservation = ModelMap::resolve('reservation');

        return $reservation::query()->withoutGlobalScopes()->exists();
    }

    protected static function booted(): void
    {
        static::creating(function (self $property): void {
            $property->setAttribute('id', self::SINGLETON_ID);
        });

        // The property is remembered for the request (ADR-0005): whatever changes it must make it be read again.
        static::saved(fn () => app(CurrentProperty::class)->forget());
        static::deleted(fn () => app(CurrentProperty::class)->forget());
    }

    protected static function newFactory(): PropertyFactory
    {
        return PropertyFactory::new();
    }

    protected function casts(): array
    {
        return [
            'check_in_hour' => 'integer',
            'check_out_hour' => 'integer',
        ];
    }
}
