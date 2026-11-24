<?php

return [
    'navigation_label' => 'Room types',
    'model_label' => 'Room type',
    'plural_model_label' => 'Room types',
    'fields' => [
        'name' => 'Name',
        'max_adults' => 'Max adults',
        'max_occupancy' => 'Max occupancy',
        'base_price' => 'Base price',
    ],
    'notifications' => [
        'cannot_delete_with_units' => 'Cannot delete room type with units assigned to it.',
        'cannot_delete_with_reservations' => 'Cannot delete a room type whose units have reservations.',
    ],
];
