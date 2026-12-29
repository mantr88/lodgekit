<?php

return [
    'navigation_label' => 'Юніти',
    'model_label' => 'юніт',
    'plural_model_label' => 'юніти',
    'fields' => [
        'name' => 'Назва',
        'room_type' => 'Тип номера',
        'status' => 'Статус',
    ],
    'status' => [
        'on_sale' => 'У продажу',
        'withdrawn' => 'Виведено з продажу',
    ],
    'filters' => [
        'room_type' => 'Тип номера',
        'withdrawn' => 'Виведено з продажу',
        'all' => 'Усі юніти',
        'withdrawn_true' => 'Лише виведені',
        'withdrawn_false' => 'Лише у продажу',
    ],
    'notifications' => [
        'cannot_delete_with_reservations' => 'Неможливо видалити юніт, за яким є бронювання.',
        'cannot_delete_with_claimed_nights' => 'Неможливо видалити юніт, за яким є зайняті ночі.',
    ],
    'actions' => [
        'withdraw' => 'Вивести з продажу',
        'return_to_sale' => 'Повернути у продаж',
    ],
];
