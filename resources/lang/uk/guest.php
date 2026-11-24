<?php

return [
    'navigation_label' => 'Гості',
    'model_label' => 'Гість',
    'plural_model_label' => 'Гості',
    'anonymised_name' => 'Анонімізований гість',
    'fields' => [
        'name' => 'Ім\'я',
        'email' => 'Електронна пошта',
        'phone' => 'Телефон',
        'notes' => 'Примітки',
        'anonymised_at' => 'Анонімізовано',
    ],
    'reservations' => [
        'title' => 'Бронювання',
        'empty' => 'У цього гостя немає бронювань',
    ],
    'actions' => [
        'anonymise' => [
            'label' => 'Анонімізувати',
            'heading' => 'Анонімізувати цього гостя?',
            'description' => 'Ім\'я, електронну пошту, телефон і примітки буде стерто назавжди без можливості відновлення. Бронювання гостя залишаться.',
            'submit' => 'Анонімізувати',
            'success' => 'Гостя анонімізовано.',
        ],
    ],
    'notifications' => [
        'cannot_delete_with_reservations' => 'Неможливо видалити гостя, у якого є бронювання.',
    ],
];
