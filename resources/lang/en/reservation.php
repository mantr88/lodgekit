<?php

return [
    'unit_required' => 'A unit is required.',
    'guest_required' => 'A guest is required.',
    'arrival_date_required' => 'An arrival date is required.',
    'departure_date_required' => 'A departure date is required.',
    'departure_must_be_after_arrival' => 'Departure date must be after arrival date.',
    'adults_min' => 'At least one adult is required.',
    'children_min' => 'Children cannot be negative.',
    'max_adults_exceeded' => 'Adults cannot exceed maximum adults (:max).',
    'max_occupancy_exceeded' => 'Total party size cannot exceed maximum occupancy (:max).',
    'unit_withdrawn' => 'The selected unit is withdrawn from sale.',
    'nightly_rate_min' => 'Nightly rate cannot be negative.',
    'status_invalid' => 'A reservation can only be created with Pending or Confirmed status.',
    'unit_not_available' => 'The unit is not available for these nights.',
    'unit_not_available_with_conflict' => 'The unit is not available for these nights (conflicts with reservation :reference on :nights).',
    'status' => [
        'pending' => 'Pending',
        'confirmed' => 'Confirmed',
        'checked_in' => 'Checked in',
        'checked_out' => 'Checked out',
        'cancelled' => 'Cancelled',
        'no_show' => 'No-show',
    ],
];
