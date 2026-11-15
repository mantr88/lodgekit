<?php

use Lodgekit\Enums\ReservationStatus;

it('defines all GLOSSARY statuses', function () {
    expect(ReservationStatus::Pending->value)->toBe('pending')
        ->and(ReservationStatus::Confirmed->value)->toBe('confirmed')
        ->and(ReservationStatus::CheckedIn->value)->toBe('checked_in')
        ->and(ReservationStatus::CheckedOut->value)->toBe('checked_out')
        ->and(ReservationStatus::Cancelled->value)->toBe('cancelled')
        ->and(ReservationStatus::NoShow->value)->toBe('no_show');
});

it('knows which statuses occupy nights according to ADR-0003', function (ReservationStatus $status, bool $occupies) {
    expect($status->occupiesNights())->toBe($occupies);
})->with([
    [ReservationStatus::Pending, true],
    [ReservationStatus::Confirmed, true],
    [ReservationStatus::CheckedIn, true],
    [ReservationStatus::CheckedOut, true],
    [ReservationStatus::Cancelled, false],
    [ReservationStatus::NoShow, false],
]);
