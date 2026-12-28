<?php

return [
    'navigation_label' => 'Units',
    'model_label' => 'unit',
    'plural_model_label' => 'units',
    'fields' => [
        'name' => 'Name',
        'room_type' => 'Room type',
        'status' => 'Status',
    ],
    'status' => [
        'on_sale' => 'On sale',
        'withdrawn' => 'Withdrawn',
    ],
    'filters' => [
        'room_type' => 'Room type',
        'withdrawn' => 'Withdrawn',
        'all' => 'All units',
        'withdrawn_true' => 'Withdrawn only',
        'withdrawn_false' => 'On sale only',
    ],
    'notifications' => [
        'cannot_delete_with_reservations' => 'Cannot delete a unit that has reservations.',
        'cannot_delete_with_claimed_nights' => 'Cannot delete a unit that has claimed nights.',
    ],
    'actions' => [
        'withdraw' => 'Withdraw',
        'return_to_sale' => 'Return to sale',
    ],
];
