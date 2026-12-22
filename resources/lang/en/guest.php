<?php

return [
    'navigation_label' => 'Guests',
    'model_label' => 'guest',
    'plural_model_label' => 'guests',
    'anonymised_name' => 'Anonymised guest',
    'fields' => [
        'name' => 'Name',
        'email' => 'Email',
        'phone' => 'Phone',
        'notes' => 'Notes',
        'anonymised_at' => 'Anonymised on',
    ],
    'reservations' => [
        'title' => 'Reservations',
        'empty' => 'This guest has no reservations',
    ],
    'actions' => [
        'create' => [
            'label' => 'New guest',
            'title' => 'Create guest',
        ],
        'anonymise' => [
            'label' => 'Anonymise',
            'heading' => 'Anonymise this guest?',
            'description' => 'The name, email, phone and notes are erased permanently and cannot be restored. The guest\'s reservations are kept.',
            'submit' => 'Anonymise',
            'success' => 'The guest has been anonymised.',
        ],
    ],
    'notifications' => [
        'cannot_delete_with_reservations' => 'Cannot delete a guest who has reservations.',
    ],
];
