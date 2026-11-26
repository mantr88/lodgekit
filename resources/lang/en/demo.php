<?php

return [
    'description' => 'Fill an empty install with demo data: a property, room types, units, guests and reservations around today',
    'force' => 'Run even though reservations already exist',
    'refused' => 'Reservations already exist. Demo data is meant for an empty install; run with --force to add it anyway.',
    'skipped' => 'Skipped a demo reservation: unit :unit cannot take it (:reason)',
    'done' => 'Demo data created: :reservations reservations.',
];
