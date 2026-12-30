<?php

declare(strict_types=1);

namespace Lodgekit;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Lodgekit\Contracts\ReservationPricing;
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Exceptions\NightsAlreadyClaimed;
use Lodgekit\Exceptions\PropertyAlreadyConfigured;
use Lodgekit\Exceptions\PropertyNotConfigured;
use Lodgekit\Exceptions\ReferenceCollisionException;
use Lodgekit\Exceptions\ReferenceUnavailable;
use Lodgekit\Exceptions\ReservationActionNotAllowed;
use Lodgekit\Exceptions\UnitNotAvailable;
use Lodgekit\Models\Guest;
use Lodgekit\Models\Property;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;
use Lodgekit\Support\CurrentProperty;
use Lodgekit\Support\Reference;
use Throwable;

/**
 * The public PHP entry point of the free edition.
 */
final class Lodgekit
{
    public static function findProperty(): ?Property
    {
        return app(CurrentProperty::class)->get();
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
     * The public availability service (GLOSSARY.md, ADR-0001, ADR-0003).
     */
    public static function availability(): AvailabilityService
    {
        return app(AvailabilityService::class);
    }

    /**
     * The public quote service (GLOSSARY.md, ADR-0004).
     */
    public static function quote(): QuoteService
    {
        return app(QuoteService::class);
    }

    /**
     * The bound pricing contract, which every total and quote comes from (ADR-0015). Before reading the totals
     * of many reservations in a row, pass them to its load() so that an extension reads its data once.
     */
    public static function pricing(): ReservationPricing
    {
        return app(ReservationPricing::class);
    }

    /**
     * The reservation actions service: what may be done to a reservation next (GLOSSARY.md).
     */
    public static function reservationActions(): ReservationActionService
    {
        return app(ReservationActionService::class);
    }

    /**
     * Performs a reservation action, the only way a reservation's status changes, and records it in the
     * Action history (GLOSSARY.md, ADR-0003). The staff member is null outside the panel.
     *
     * @throws PropertyNotConfigured
     * @throws ReservationActionNotAllowed
     * @throws UnitNotAvailable
     */
    public static function performReservationAction(Reservation $reservation, ReservationActionType $action, ?Model $staff = null): Reservation
    {
        return self::reservationActions()->perform($reservation, $action, $staff);
    }

    /**
     * Creates a reservation through the single domain entry point (GLOSSARY.md, ADR-0003). The pricing
     * contract receives the attributes as passed, including ones Lodgekit does not know (ADR-0015).
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     * @throws PropertyNotConfigured
     * @throws UnitNotAvailable
     */
    public static function createReservation(array $attributes, ?Model $createdBy = null): Reservation
    {
        $reservationModel = ModelMap::resolve('reservation');

        [
            'unit' => $unit,
            'guest' => $guest,
            'arrival' => $arrival,
            'departure' => $departure,
            'adults' => $adults,
            'children' => $children,
            'roomType' => $roomType,
        ] = self::resolveReservationDetails($attributes, refuseWithdrawnUnit: true);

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

        $nightlyRate = self::resolveNightlyRate($attributes, $roomType);

        $creator = $createdBy;

        $nights = self::nightsBetween($arrival, $departure);

        if ($status->occupiesNights()) {
            self::refuseTakenNights($unit->id, $nights);
        }

        $maxReferenceAttempts = 5;
        $attempt = 0;

        while (true) {
            $attempt++;
            $reference = self::drawFreeReference();

            try {
                return DB::transaction(function () use (
                    $attributes,
                    $reservationModel,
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
                        self::claimNights($res->id, $unit->id, $nights);
                    }

                    self::pricing()->reservationSaved(new ReservationChange(
                        after: $res->newQueryWithoutScopes()->findOrFail($res->getKey()),
                        attributes: $attributes,
                    ));

                    return $res;
                }, attempts: 5);
            } catch (ReferenceCollisionException $e) {
                if ($attempt >= $maxReferenceAttempts) {
                    throw ReferenceUnavailable::afterAttempts($maxReferenceAttempts, $e);
                }

                continue;
            } catch (NightsAlreadyClaimed) {
                // Losing race caught outside transaction (ADR-0003)
                self::failLostRace($unit->id, $nights);
            }
        }
    }

    /**
     * Edits a reservation's guest, unit, dates, party size or nightly rate through the same overbooking guard
     * as creation (GLOSSARY.md, ADR-0003). Attributes that are left out keep their current value. The Reference
     * and the status never change here: statuses move only through reservation actions. The pricing contract
     * receives the attributes as passed, including ones Lodgekit does not know (ADR-0015).
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     * @throws PropertyNotConfigured
     * @throws UnitNotAvailable
     */
    public static function updateReservation(Reservation $reservation, array $attributes): Reservation
    {
        $nightModel = ModelMap::resolve('reservation_night');

        $editable = array_intersect_key($attributes, array_flip([
            'unit_id', 'unit', 'guest_id', 'guest', 'arrival_date', 'departure_date', 'adults', 'children', 'nightly_rate',
        ]));

        // An explicit unit_id or guest_id wins over a model, as in createReservation().
        if (array_key_exists('unit', $editable) && ! array_key_exists('unit_id', $editable)) {
            $editable['unit_id'] = $editable['unit'] instanceof Model ? $editable['unit']->getKey() : null;
        }
        if (array_key_exists('guest', $editable) && ! array_key_exists('guest_id', $editable)) {
            $editable['guest_id'] = $editable['guest'] instanceof Model ? $editable['guest']->getKey() : null;
        }
        unset($editable['unit'], $editable['guest']);

        $merged = [
            'unit_id' => $reservation->unit_id,
            'guest_id' => $reservation->guest_id,
            'arrival_date' => $reservation->arrival_date->toDateString(),
            'departure_date' => $reservation->departure_date->toDateString(),
            'adults' => $reservation->adults,
            'children' => $reservation->children,
            'nightly_rate' => $reservation->nightly_rate,
            ...$editable,
        ];

        // A reservation that stays on its withdrawn unit remains editable; moving onto one is refused.
        $unitChanged = (int) $merged['unit_id'] !== $reservation->unit_id;

        [
            'unit' => $unit,
            'guest' => $guest,
            'arrival' => $arrival,
            'departure' => $departure,
            'adults' => $adults,
            'children' => $children,
            'roomType' => $roomType,
        ] = self::resolveReservationDetails($merged, refuseWithdrawnUnit: $unitChanged);

        $nightlyRate = self::resolveNightlyRate($merged, $roomType);

        $nights = self::nightsBetween($arrival, $departure);

        $occupies = $reservation->status->occupiesNights();
        $nightsChanged = $unitChanged
            || $arrival->toDateString() !== $reservation->arrival_date->toDateString()
            || $departure->toDateString() !== $reservation->departure_date->toDateString();

        if ($occupies && $nightsChanged) {
            self::refuseTakenNights($unit->id, $nights, $reservation);
        }

        // A rollback does not undo what was written to the model, and save() skips what it thinks is saved:
        // without this, a retry after a deadlock would not write the row, and the caller would keep refused values
        $attributesBefore = $reservation->getAttributes();
        $originalBefore = $reservation->getRawOriginal();
        $restore = fn (): Reservation => $reservation->setRawAttributes($originalBefore, true)->setRawAttributes($attributesBefore);

        try {
            DB::transaction(function () use ($reservation, $attributes, $restore, $nightModel, $unit, $guest, $arrival, $departure, $adults, $children, $nightlyRate, $nights, $occupies, $nightsChanged): void {
                $restore();

                // The stored row, not the caller's model, which may be stale or already changed
                $before = $reservation->newQueryWithoutScopes()->lockForUpdate()->findOrFail($reservation->getKey());

                $reservation->unit_id = $unit->id;
                $reservation->guest_id = $guest->id;
                $reservation->arrival_date = $arrival;
                $reservation->departure_date = $departure;
                $reservation->adults = $adults;
                $reservation->children = $children;
                $reservation->nightly_rate = $nightlyRate;
                $reservation->save();

                if ($occupies && $nightsChanged) {
                    $nightModel::query()->where('reservation_id', $reservation->id)->delete();

                    self::claimNights($reservation->id, $unit->id, $nights);
                }

                self::pricing()->reservationSaved(new ReservationChange(
                    after: $reservation->newQueryWithoutScopes()->findOrFail($reservation->getKey()),
                    before: $before,
                    attributes: $attributes,
                ));
            }, attempts: 5);
        } catch (NightsAlreadyClaimed) {
            // Losing race caught outside transaction (ADR-0003)
            $reservation->refresh();

            self::failLostRace($unit->id, $nights, $reservation);
        } catch (Throwable $exception) {
            $restore();

            throw $exception;
        }

        return $reservation;
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array{unit: Unit, guest: Guest, arrival: CarbonImmutable, departure: CarbonImmutable, adults: int, children: int, roomType: RoomType}
     *
     * @throws ValidationException
     * @throws PropertyNotConfigured
     */
    private static function resolveReservationDetails(array $attributes, bool $refuseWithdrawnUnit): array
    {
        $property = self::property();

        $unitModel = ModelMap::resolve('unit');
        $guestModel = ModelMap::resolve('guest');

        $unitId = $attributes['unit_id'] ?? (($attributes['unit'] ?? null) instanceof Model ? $attributes['unit']->getKey() : null);
        /** @var Unit|null $unit */
        $unit = $unitId ? $unitModel::query()->with('roomType')->find($unitId) : null;
        if ($unit === null) {
            throw ValidationException::withMessages(['unit_id' => (string) __('lodgekit::reservation.unit_required')]);
        }

        $guestId = $attributes['guest_id'] ?? (($attributes['guest'] ?? null) instanceof Model ? $attributes['guest']->getKey() : null);
        /** @var Guest|null $guest */
        $guest = $guestId ? $guestModel::query()->find($guestId) : null;
        if ($guest === null) {
            throw ValidationException::withMessages(['guest_id' => (string) __('lodgekit::reservation.guest_required')]);
        }

        if ($refuseWithdrawnUnit && $unit->isWithdrawn()) {
            throw ValidationException::withMessages(['unit_id' => (string) __('lodgekit::reservation.unit_withdrawn')]);
        }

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

        $adults = isset($attributes['adults']) ? (int) $attributes['adults'] : 1;
        $children = isset($attributes['children']) ? (int) $attributes['children'] : 0;
        $roomType = $unit->roomType;

        if ($adults < 1) {
            throw ValidationException::withMessages(['adults' => (string) __('lodgekit::reservation.adults_min')]);
        }
        if ($adults > $roomType->max_adults) {
            throw ValidationException::withMessages(['adults' => self::overLimitMessage('max_adults_exceeded', $unit, $roomType->max_adults)]);
        }
        if ($children < 0) {
            throw ValidationException::withMessages(['children' => (string) __('lodgekit::reservation.children_min')]);
        }
        if (($adults + $children) > $roomType->max_occupancy) {
            throw ValidationException::withMessages(['children' => self::overLimitMessage('max_occupancy_exceeded', $unit, $roomType->max_occupancy)]);
        }

        return [
            'unit' => $unit,
            'guest' => $guest,
            'arrival' => $arrival,
            'departure' => $departure,
            'adults' => $adults,
            'children' => $children,
            'roomType' => $roomType,
        ];
    }

    private static function overLimitMessage(string $key, Unit $unit, int $max): string
    {
        return trans_choice('lodgekit::reservation.' . $key, $max, [
            'max' => $max,
            'unit' => $unit->name,
            'room_type' => $unit->roomType->name,
        ]);
    }

    /**
     * The nightly rate in minor units: the given one, or the room type's base price (GLOSSARY.md, ADR-0004).
     *
     * @param  array<string, mixed>  $attributes
     *
     * @throws ValidationException
     */
    private static function resolveNightlyRate(array $attributes, RoomType $roomType): int
    {
        if (array_key_exists('nightly_rate', $attributes) && $attributes['nightly_rate'] !== null) {
            // Minor units are whole numbers: casting "1234.56" would silently store 1234 (12.34 instead of 1234.56)
            $nightlyRate = filter_var($attributes['nightly_rate'], FILTER_VALIDATE_INT);

            if ($nightlyRate === false) {
                throw ValidationException::withMessages(['nightly_rate' => (string) __('lodgekit::reservation.nightly_rate_integer')]);
            }
        } else {
            $nightlyRate = $roomType->base_price;
        }

        if ($nightlyRate < 0) {
            throw ValidationException::withMessages(['nightly_rate' => (string) __('lodgekit::reservation.nightly_rate_min')]);
        }

        return $nightlyRate;
    }

    /**
     * The calendar dates of the nights from arrival up to, not including, departure, in ascending order.
     *
     * @internal Shared with the reservation actions service.
     *
     * @return list<string>
     */
    public static function nightsBetween(CarbonImmutable $arrival, CarbonImmutable $departure): array
    {
        $nights = [];
        $cursor = $arrival;
        while ($cursor->lt($departure)) {
            $nights[] = $cursor->toDateString();
            $cursor = $cursor->addDay();
        }

        return $nights;
    }

    /**
     * Writes the night rows of a reservation, the overbooking guard (ADR-0003). Call it inside a transaction.
     *
     * @internal Shared with the reservation actions service.
     *
     * @param  list<string>  $nights
     *
     * @throws NightsAlreadyClaimed
     */
    public static function claimNights(int $reservationId, int $unitId, array $nights): void
    {
        $nightModel = ModelMap::resolve('reservation_night');

        try {
            $nightModel::query()->insert(array_map(
                fn (string $night): array => [
                    'reservation_id' => $reservationId,
                    'unit_id' => $unitId,
                    'night' => $night,
                ],
                $nights,
            ));
        } catch (UniqueConstraintViolationException $exception) {
            throw new NightsAlreadyClaimed('Nights already claimed', 0, $exception);
        }
    }

    /**
     * Draws an unused reference code, checking that it is free before transaction (GLOSSARY.md).
     */
    private static function drawFreeReference(): string
    {
        $reservationModel = ModelMap::resolve('reservation');

        for ($i = 0; $i < 5; $i++) {
            $code = Reference::generate();
            if (! $reservationModel::query()->where('reference', $code)->exists()) {
                return $code;
            }
        }

        throw ReferenceUnavailable::afterAttempts(5);
    }

    /**
     * The friendly pre-check before nights are written: refuses them when another reservation, or a claim without
     * a reservation, already holds any (ADR-0003). The unique index on the night rows is the guarantee.
     *
     * @internal Shared with the reservation actions service.
     *
     * @param  non-empty-list<string>  $nights  Consecutive, ascending
     *
     * @throws UnitNotAvailable
     */
    public static function refuseTakenNights(int $unitId, array $nights, ?Reservation $ignore = null): void
    {
        $departure = CarbonImmutable::parse($nights[count($nights) - 1])->addDay();

        $conflict = self::availability()->findConflictingReservation($unitId, $nights[0], $departure, $ignore);

        if ($conflict instanceof Reservation) {
            self::failUnavailableUnit($unitId, $conflict, $nights);
        }

        $claimed = self::availability()->nightsClaimedWithoutReservation($unitId, $nights);

        if ($claimed !== []) {
            self::failUnavailableUnit($unitId, null, $claimed);
        }
    }

    /**
     * Refuses a write that the unique index on the night rows stopped, looking up what holds the nights now.
     *
     * @internal Shared with the reservation actions service.
     *
     * @param  list<string>  $nights
     *
     * @throws UnitNotAvailable
     */
    public static function failLostRace(int $unitId, array $nights, ?Reservation $ignore = null): never
    {
        $nightModel = ModelMap::resolve('reservation_night');

        /** @var ReservationNight|null $conflictingNight */
        $conflictingNight = $nightModel::query()
            ->where('unit_id', $unitId)
            ->whereIn('night', $nights)
            ->whereNotNull('reservation_id')
            ->when($ignore, fn (Builder $query, Reservation $reservation): Builder => $query->where('reservation_id', '!=', $reservation->id))
            ->with('reservation')
            ->first();

        $conflict = $conflictingNight?->reservation;

        self::failUnavailableUnit(
            $unitId,
            $conflict,
            $conflict instanceof Reservation ? $nights : self::availability()->nightsClaimedWithoutReservation($unitId, $nights),
        );
    }

    /**
     * Reports that a unit is not available for the requested nights (ADR-0003).
     *
     * @internal Shared with the reservation actions service.
     *
     * @param  list<string>  $nights  The requested nights when a reservation conflicts, otherwise the claimed ones
     */
    public static function failUnavailableUnit(int $unitId, ?Reservation $conflictingReservation, array $nights): never
    {
        $conflictingNights = $nights;

        if ($conflictingReservation instanceof Reservation) {
            $nightModel = ModelMap::resolve('reservation_night');

            $conflictingNights = $nightModel::query()
                ->where('reservation_id', $conflictingReservation->id)
                ->whereIn('night', $nights)
                ->orderBy('night')
                ->pluck('night')
                ->map(fn ($night): string => $night instanceof DateTimeInterface ? $night->format('Y-m-d') : substr((string) $night, 0, 10))
                ->all();
        }

        /** @var Unit|null $unit */
        $unit = ModelMap::resolve('unit')::query()->with('roomType')->find($unitId);

        throw UnitNotAvailable::forNights($conflictingReservation, $conflictingNights, $unit);
    }
}
