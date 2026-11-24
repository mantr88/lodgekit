<?php

declare(strict_types=1);

namespace Lodgekit;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Exceptions\PropertyNotConfigured;
use Lodgekit\Exceptions\ReservationActionNotAllowed;
use Lodgekit\Exceptions\UnitNotAvailable;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationAction;
use Lodgekit\Models\ReservationNight;

/**
 * Public PHP API: reservation actions (GLOSSARY.md, ADR-0003).
 *
 * The only way a reservation's status changes. Every action is checked against the reservation's current
 * status in the domain, moves the night rows in the same transaction when it starts or stops occupying
 * nights, and is recorded in the Action history.
 */
class ReservationActionService
{
    /**
     * Whether the action may be performed on the reservation now.
     *
     * @throws PropertyNotConfigured
     */
    public function can(Reservation $reservation, ReservationActionType $action): bool
    {
        if (! in_array($reservation->status, $action->fromStatuses(), true)) {
            return false;
        }

        return match ($action) {
            // Before the arrival date the guest's refusal is a cancellation (GLOSSARY.md)
            ReservationActionType::MarkNoShow => $reservation->arrival_date->toDateString() <= Lodgekit::property()->today()->toDateString(),
            // The check-out can be undone only on the day it happened, in the property's time zone
            ReservationActionType::UndoCheckOut => $reservation->latestAction(ReservationActionType::CheckOut)?->performedAtInPropertyTimezone()->toDateString() === Lodgekit::property()->today()->toDateString(),
            default => true,
        };
    }

    /**
     * The actions that may be performed on the reservation now, in a fixed order.
     *
     * @return list<ReservationActionType>
     *
     * @throws PropertyNotConfigured
     */
    public function allowed(Reservation $reservation): array
    {
        return array_values(array_filter(
            ReservationActionType::cases(),
            fn (ReservationActionType $action): bool => $this->can($reservation, $action),
        ));
    }

    /**
     * Performs the action and records it in the Action history, in one transaction. The staff member is
     * null for an action performed outside the panel.
     *
     * An early check-in moves the arrival date to today and an early check-out sets the departure date to
     * today (keeping the previous one, so an undo can restore it); Reopen, Undo check-out and an early
     * check-in claim nights again through the overbooking guard.
     *
     * @throws PropertyNotConfigured
     * @throws ReservationActionNotAllowed
     * @throws UnitNotAvailable
     */
    public function perform(Reservation $reservation, ReservationActionType $action, ?Model $staff = null): Reservation
    {
        $today = Lodgekit::property()->today()->toDateString();

        /** @var list<string> $claimedNights */
        $claimedNights = [];

        try {
            DB::transaction(function () use ($reservation, $action, $staff, $today, &$claimedNights): void {
                $this->performInTransaction($reservation, $action, $staff, $today, $claimedNights);
            }, attempts: 5);
        } catch (UniqueConstraintViolationException $exception) {
            // Losing race caught outside transaction (ADR-0003)
            if ($claimedNights === []) {
                throw $exception;
            }

            /** @var class-string<ReservationNight> $nightModel */
            $nightModel = ModelMap::resolve('reservation_night');

            /** @var ReservationNight|null $conflictingNight */
            $conflictingNight = $nightModel::query()
                ->where('unit_id', $reservation->unit_id)
                ->whereIn('night', $claimedNights)
                ->where('reservation_id', '!=', $reservation->id)
                ->with('reservation')
                ->first();

            Lodgekit::failUnavailableUnit($conflictingNight?->reservation, $claimedNights);
        }

        return $reservation->refresh();
    }

    /**
     * @param  list<string>  $claimedNights  Filled with the nights the action claims, for reporting a lost race
     */
    private function performInTransaction(Reservation $reservation, ReservationActionType $action, ?Model $staff, string $today, array &$claimedNights): void
    {
        /** @var class-string<Reservation> $reservationModel */
        $reservationModel = ModelMap::resolve('reservation');
        /** @var class-string<ReservationNight> $nightModel */
        $nightModel = ModelMap::resolve('reservation_night');
        /** @var class-string<ReservationAction> $actionModel */
        $actionModel = ModelMap::resolve('reservation_action');

        // Judge the action on the stored state, not on a possibly stale model
        $locked = $reservationModel::query()->whereKey($reservation->getKey())->lockForUpdate()->firstOrFail();

        if (! $this->can($locked, $action)) {
            throw ReservationActionNotAllowed::for($locked, $action);
        }

        $from = $locked->status;
        $to = $action->toStatus();

        $originalArrival = $locked->arrival_date->toDateString();
        $originalDeparture = $locked->departure_date->toDateString();
        $arrival = $originalArrival;
        $departure = $originalDeparture;
        $departureBeforeCheckout = $locked->departure_date_before_checkout?->toDateString();

        if ($action === ReservationActionType::CheckIn && $arrival > $today) {
            $arrival = $today;
        }

        if ($action === ReservationActionType::CheckOut) {
            // A stay keeps at least one night
            $earliest = CarbonImmutable::parse($arrival)->addDay()->toDateString();
            $newDeparture = max($today, $earliest);

            if ($newDeparture < $departure) {
                $departureBeforeCheckout = $departure;
                $departure = $newDeparture;
            }
        }

        if ($action === ReservationActionType::UndoCheckOut && $departureBeforeCheckout !== null) {
            $departure = $departureBeforeCheckout;
            $departureBeforeCheckout = null;
        }

        $datesChanged = $arrival !== $originalArrival || $departure !== $originalDeparture;
        $claims = $to->occupiesNights() && (! $from->occupiesNights() || $datesChanged);

        if ($claims) {
            $claimedNights = Lodgekit::nightsBetween(CarbonImmutable::parse($arrival), CarbonImmutable::parse($departure));

            $conflict = Lodgekit::availability()->findConflictingReservation($locked->unit_id, $arrival, $departure, $locked);

            if ($conflict instanceof Reservation) {
                Lodgekit::failUnavailableUnit($conflict, $claimedNights);
            }
        }

        $locked->status = $to;
        $locked->arrival_date = CarbonImmutable::parse($arrival);
        $locked->departure_date = CarbonImmutable::parse($departure);
        $locked->departure_date_before_checkout = $departureBeforeCheckout === null ? null : CarbonImmutable::parse($departureBeforeCheckout);
        $locked->save();

        if (! $to->occupiesNights()) {
            $nightModel::query()->where('reservation_id', $locked->id)->delete();
        } elseif ($claims) {
            $nightModel::query()->where('reservation_id', $locked->id)->delete();

            $nightModel::query()->insert(array_map(
                fn (string $night): array => [
                    'reservation_id' => $locked->id,
                    'unit_id' => $locked->unit_id,
                    'night' => $night,
                ],
                $claimedNights,
            ));
        }

        $actionModel::query()->create([
            'reservation_id' => $locked->id,
            'action' => $action,
            'from_status' => $from,
            'to_status' => $to,
            'staff_type' => $staff?->getMorphClass(),
            'staff_id' => $staff?->getKey(),
            'performed_at' => now('UTC')->toImmutable(),
        ]);
    }
}
