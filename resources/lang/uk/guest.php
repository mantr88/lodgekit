<?php

return [
    'navigation_label' => 'Гості',
    'model_label' => 'Гість',
    'plural_model_label' => 'Гості',
    'fields' => [
        'name' => 'Ім\'я',
        'email' => 'Електронна пошта',
        'phone' => 'Телефон',
        'notes' => 'Примітки',
    ],
    'notifications' => [
        'cannot_delete_with_reservations' => 'Неможливо видалити гостя, у якого є бронювання.',
    ],
];
