<?php

declare(strict_types=1);

namespace Lodgekit;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Exceptions\PropertyAlreadyConfigured;
use Lodgekit\Exceptions\PropertyNotConfigured;
use Lodgekit\Exceptions\ReferenceCollisionException;
use Lodgekit\Exceptions\UnitNotAvailable;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Property;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\Unit;
use Lodgekit\Support\Reference;
use RuntimeException;

/**
 * The public PHP entry point of the free edition.
 */
final class Lodgekit
{
    public static function findProperty(): ?Property
    {
        /** @var Property|null */
        return ModelMap::resolve('property')::query()->first();
    }

    public static function hasProperty(): bool
    {
        return self::findProperty() instanceof Property;
    }

    /**
     * @throws PropertyNotConfigured when staff have not set the property up yet
     */
    public static function property(): Property
    {
        return self::findProperty() ?? throw PropertyNotConfigured::make();
    }

    /**
     * Sets the property up. The only way it comes into existence; nothing is seeded or created lazily.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     * @throws PropertyAlreadyConfigured
     */
    public static function createProperty(array $attributes): Property
    {
        /** @var class-string<Property> $model */
        $model = ModelMap::resolve('property');

        $data = Validator::make($attributes, $model::validationRules())->validate();

        if (self::hasProperty()) {
            throw PropertyAlreadyConfigured::make();
        }

        try {
            /** @var Property */
            return $model::query()->create($data);
        } catch (UniqueConstraintViolationException) {
            throw PropertyAlreadyConfigured::make();
        }
    }

    /**
     * Updates the property. Attributes that are left out keep their current value.
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     * @throws PropertyNotConfigured
     */
    public static function updateProperty(array $attributes): Property
    {
        $property = self::property();

        /** @var class-string<Property> $model */
        $model = ModelMap::resolve('property');

        $rules = $model::validationRules();

        $data = Validator::make(
            [...$property->only(array_keys($rules)), ...$attributes],
            $rules,
        )->validate();

        if ($data['currency'] !== $property->currency && $property->isCurrencyLocked()) {
            throw ValidationException::withMessages([
                'currency' => __('lodgekit::property.currency_locked'),
            ]);
        }

        $property->update($data);

        return $property;
    }

    /**
     * Finds a reservation by Reference, normalising input (GLOSSARY.md).
     */
    public static function findReservation(string $reference): ?Reservation
    {
        /** @var class-string<Reservation> $model */
        $model = ModelMap::resolve('reservation');

        return $model::findByReference($reference);
    }

    /**
     * Creates a reservation through the single domain entry point (GLOSSARY.md, ADR-0003).
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     * @throws PropertyNotConfigured
     * @throws UnitNotAvailable
     */
    public static function createReservation(array $attributes, ?Model $createdBy = null): Reservation
    {
        $property = self::property();

        /** @var class-string<Reservation> $reservationModel */
        $reservationModel = ModelMap::resolve('reservation');
        /** @var class-string<Unit> $unitModel */
        $unitModel = ModelMap::resolve('unit');
        /** @var class-string<Guest> $guestModel */
        $guestModel = ModelMap::resolve('guest');
        /** @var class-string<ReservationNight> $nightModel */
        $nightModel = ModelMap::resolve('reservation_night');

        // 1. Resolve unit
        $unitId = $attributes['unit_id'] ?? (($attributes['unit'] ?? null) instanceof Model ? $attributes['unit']->getKey() : null);
        /** @var Unit|null $unit */
        $unit = $unitId ? $unitModel::query()->with('roomType')->find($unitId) : null;
        if ($unit === null) {
            throw ValidationException::withMessages(['unit_id' => (string) __('lodgekit::reservation.unit_required')]);
        }

        // 2. Resolve guest
        $guestId = $attributes['guest_id'] ?? (($attributes['guest'] ?? null) instanceof Model ? $attributes['guest']->getKey() : null);
        /** @var Guest|null $guest */
        $guest = $guestId ? $guestModel::query()->find($guestId) : null;
        if ($guest === null) {
            throw ValidationException::withMessages(['guest_id' => (string) __('lodgekit::reservation.guest_required')]);
        }

        // 3. Unit withdrawn check
        if ($unit->isWithdrawn()) {
            throw ValidationException::withMessages(['unit_id' => (string) __('lodgekit::reservation.unit_withdrawn')]);
        }

        // 4. Dates validation
        if (empty($attributes['arrival_date'])) {
            throw ValidationException::withMessages(['arrival_date' => (string) __('lodgekit::reservation.arrival_date_required')]);
        }
        if (empty($attributes['departure_date'])) {
            throw ValidationException::withMessages(['departure_date' => (string) __('lodgekit::reservation.departure_date_required')]);
        }

        $arrival = CarbonImmutable::parse((string) $attributes['arrival_date'], $property->timezone)->startOfDay();
        $departure = CarbonImmutable::parse((string) $attributes['departure_date'], $property->timezone)->startOfDay();

        if ($departure->lte($arrival)) {
            throw ValidationException::withMessages(['departure_date' => (string) __('lodgekit::reservation.departure_must_be_after_arrival')]);
        }

        // 5. Capacity validation
        $adults = isset($attributes['adults']) ? (int) $attributes['adults'] : 1;
        $children = isset($attributes['children']) ? (int) $attributes['children'] : 0;
        $roomType = $unit->roomType;

        if ($adults < 1) {
            throw ValidationException::withMessages(['adults' => (string) __('lodgekit::reservation.adults_min')]);
        }
        if ($adults > $roomType->max_adults) {
            throw ValidationException::withMessages(['adults' => (string) __('lodgekit::reservation.max_adults_exceeded', ['max' => $roomType->max_adults])]);
        }
        if ($children < 0) {
            throw ValidationException::withMessages(['children' => (string) __('lodgekit::reservation.children_min')]);
        }
        if (($adults + $children) > $roomType->max_occupancy) {
            throw ValidationException::withMessages(['occupancy' => (string) __('lodgekit::reservation.max_occupancy_exceeded', ['max' => $roomType->max_occupancy])]);
        }

        // 6. Status
        $statusInput = $attributes['status'] ?? ReservationStatus::Confirmed;
        if ($statusInput instanceof ReservationStatus) {
            $status = $statusInput;
        } elseif (is_string($statusInput)) {
            $status = ReservationStatus::tryFrom($statusInput);
        } else {
            $status = null;
        }

        if ($status === null || ! in_array($status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true)) {
            throw ValidationException::withMessages(['status' => (string) __('lodgekit::reservation.status_invalid')]);
        }

        // 7. Nightly rate
        $nightlyRate = array_key_exists('nightly_rate', $attributes) && $attributes['nightly_rate'] !== null
            ? (int) $attributes['nightly_rate']
            : $roomType->base_price;

        if ($nightlyRate < 0) {
            throw ValidationException::withMessages(['nightly_rate' => (string) __('lodgekit::reservation.nightly_rate_min')]);
        }

        // 8. Created by
        $creator = $createdBy;

        // 9. Generate calendar dates for nights (in ascending order)
        $nights = [];
        $cursor = $arrival;
        while ($cursor->lt($departure)) {
            $nights[] = $cursor->toDateString();
            $cursor = $cursor->addDay();
        }

        // 10. Friendly pre-check for availability
        if ($status->occupiesNights()) {
            /** @var ReservationNight|null $conflict */
            $conflict = $nightModel::query()
                ->where('unit_id', $unit->id)
                ->whereIn('night', $nights)
                ->with('reservation')
                ->first();

            if ($conflict !== null) {
                self::failUnavailableUnit($conflict->reservation, $nights);
            }
        }

        // 11. Transaction with reference retry
        $maxReferenceAttempts = 5;
        $attempt = 0;

        while (true) {
            $attempt++;
            $reference = self::drawFreeReference();

            try {
                /** @var Reservation $reservation */
                $reservation = DB::transaction(function () use (
                    $reservationModel,
                    $nightModel,
                    $unit,
                    $guest,
                    $arrival,
                    $departure,
                    $adults,
                    $children,
                    $nightlyRate,
                    $status,
                    $reference,
                    $creator,
                    $nights,
                ) {
                    /** @var Reservation $res */
                    $res = new $reservationModel;
                    $res->unit_id = $unit->id;
                    $res->guest_id = $guest->id;
                    $res->arrival_date = $arrival;
                    $res->departure_date = $departure;
                    $res->departure_date_before_checkout = null;
                    $res->adults = $adults;
                    $res->children = $children;
                    $res->nightly_rate = $nightlyRate;
                    $res->status = $status;
                    $res->reference = $reference;

                    if ($creator instanceof Model) {
                        $res->createdBy()->associate($creator);
                    }

                    try {
                        $res->save();
                    } catch (UniqueConstraintViolationException $e) {
                        throw new ReferenceCollisionException('Reservation reference collision', 0, $e);
                    }

                    if ($status->occupiesNights()) {
                        $nightRows = [];
                        foreach ($nights as $nightDate) {
                            $nightRows[] = [
                                'reservation_id' => $res->id,
                                'unit_id' => $unit->id,
                                'night' => $nightDate,
                            ];
                        }
                        $nightModel::query()->insert($nightRows);
                    }

                    return $res;
                }, attempts: 5);

                return $reservation;
            } catch (ReferenceCollisionException $e) {
                if ($attempt >= $maxReferenceAttempts) {
                    throw new RuntimeException('Failed to generate a unique reservation reference after 5 attempts.', 0, $e);
                }

                continue;
            } catch (UniqueConstraintViolationException $e) {
                if (self::isReferenceCollision($e)) {
                    if ($attempt >= $maxReferenceAttempts) {
                        throw new RuntimeException('Failed to generate a unique reservation reference after 5 attempts.', 0, $e);
                    }

                    continue;
                }

                // Losing race caught outside transaction (ADR-0003)
                /** @var ReservationNight|null $conflictingNight */
                $conflictingNight = $nightModel::query()
                    ->where('unit_id', $unit->id)
                    ->whereIn('night', $nights)
                    ->with('reservation')
                    ->first();

                self::failUnavailableUnit($conflictingNight?->reservation, $nights);
            }
        }
    }

    /**
     * Checks if a unique constraint exception was caused by reference column collision.
     */
    private static function isReferenceCollision(UniqueConstraintViolationException $e): bool
    {
        $sql = strtolower($e->getSql());
        if ($sql !== '') {
            return ! str_contains($sql, 'reservation_nights');
        }

        $message = strtolower($e->getMessage());

        return str_contains($message, 'reference') && ! str_contains($message, 'reservation_nights');
    }

    /**
     * Draws an unused reference code, checking that it is free before transaction (GLOSSARY.md).
     */
    private static function drawFreeReference(): string
    {
        /** @var class-string<Reservation> $reservationModel */
        $reservationModel = ModelMap::resolve('reservation');

        do {
            $code = Reference::generate();
        } while ($reservationModel::query()->where('reference', $code)->exists());

        return $code;
    }

    /**
     * Reports that a unit is not available for the requested nights (ADR-0003).
     *
     * @param  list<string>  $nights
     */
    private static function failUnavailableUnit(?Reservation $conflictingReservation, array $nights): never
    {
        $conflictingNights = [];

        if ($conflictingReservation instanceof Reservation) {
            /** @var class-string<ReservationNight> $nightModel */
            $nightModel = ModelMap::resolve('reservation_night');

            /** @var list<string> $conflictingNights */
            $conflictingNights = $nightModel::query()
                ->where('reservation_id', $conflictingReservation->id)
                ->whereIn('night', $nights)
                ->orderBy('night')
                ->pluck('night')
                ->all();
        }

        throw UnitNotAvailable::forNights($conflictingReservation, $conflictingNights);
    }
}
