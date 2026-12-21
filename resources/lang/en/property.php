<?php

return [
    'navigation_label' => 'Property',
    'title' => 'Property settings',
    'saved' => 'Property saved',
    'currency_locked' => 'The currency cannot be changed because the property already has reservations.',
    'fields' => [
        'name' => 'Name',
        'address' => 'Address',
        'timezone' => 'Time zone',
        'currency' => 'Currency',
        'check_in_hour' => 'Check-in hour',
        'check_out_hour' => 'Check-out hour',
    ],
    'placeholders' => [
        'timezone' => "Choose the property's time zone",
    ],
    'helpers' => [
        'timezone' => 'Sets what “today” means for arrivals, departures, overdue and no-show, and for the dashboard. Pick the time zone where the property is located.',
    ],
    'actions' => [
        'save' => 'Save',
    ],
];
