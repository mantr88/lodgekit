<?php

return [
    'unit_required' => 'Необхідно вказати юніт.',
    'guest_required' => 'Необхідно вказати гостя.',
    'arrival_date_required' => 'Необхідно вказати дату заїзду.',
    'departure_date_required' => 'Необхідно вказати дату виїзду.',
    'departure_must_be_after_arrival' => 'Дата виїзду має бути пізнішою за дату заїзду.',
    'adults_min' => 'Має бути щонайменше один дорослий.',
    'children_min' => 'Кількість дітей не може бути від’ємною.',
    'max_adults_exceeded' => 'Кількість дорослих не може перевищувати максимум (:max).',
    'max_occupancy_exceeded' => 'Загальна кількість гостей не може перевищувати максимальну місткість (:max).',
    'unit_withdrawn' => 'Обраний юніт знято з продажу.',
    'nightly_rate_min' => 'Ціна за ніч не може бути від’ємною.',
    'status_invalid' => 'Бронювання можна створити лише зі статусом «Очікує» або «Підтверджено».',
    'unit_not_available' => 'Юніт недоступний на ці ночі.',
    'unit_not_available_with_conflict' => 'Юніт недоступний на ці ночі (конфлікт із бронюванням :reference на :nights).',
    'status' => [
        'pending' => 'Очікує',
        'confirmed' => 'Підтверджено',
        'checked_in' => 'Заселено',
        'checked_out' => 'Виселено',
        'cancelled' => 'Скасовано',
        'no_show' => 'Неприбуття',
    ],
];
