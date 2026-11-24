<?php

return [
    'navigation_label' => 'Guests',
    'model_label' => 'Guest',
    'plural_model_label' => 'Guests',
    'fields' => [
        'name' => 'Name',
        'email' => 'Email',
        'phone' => 'Phone',
        'notes' => 'Notes',
    ],
    'notifications' => [
        'cannot_delete_with_reservations' => 'Cannot delete a guest who has reservations.',
    ],
];
