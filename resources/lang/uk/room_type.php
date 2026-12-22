<?php

return [
    'navigation_label' => 'Типи номерів',
    'model_label' => 'тип номера',
    'plural_model_label' => 'типи номерів',
    'fields' => [
        'name' => 'Назва',
        'max_adults' => 'Макс. дорослих',
        'max_occupancy' => 'Макс. місткість',
        'base_price' => 'Базова ціна',
    ],
    'notifications' => [
        'cannot_delete_with_units' => 'Неможливо видалити тип номера, до якого прив\'язані юніти.',
        'cannot_delete_with_reservations' => 'Неможливо видалити тип номера, юніти якого мають бронювання.',
    ],
];
