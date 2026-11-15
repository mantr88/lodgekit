<?php

use Lodgekit\Models\Guest;
use Lodgekit\Models\Property;
use Lodgekit\Models\Reservation;
use Lodgekit\Models\ReservationNight;
use Lodgekit\Models\RoomType;
use Lodgekit\Models\Unit;

return [

    /*
    |--------------------------------------------------------------------------
    | Models
    |--------------------------------------------------------------------------
    |
    | Every Lodgekit model can be replaced by a class that extends it. Lodgekit
    | always resolves model classes through this map, inside and outside of
    | Filament panels (services, queued jobs, console commands). A replacement
    | must extend the model it replaces.
    |
    | Models that arrive with later releases are listed by name until their
    | classes exist.
    |
    */

    'models' => [
        'property' => Property::class,
        'room_type' => RoomType::class,
        'unit' => Unit::class,
        'guest' => Guest::class,
        'reservation' => Reservation::class,
        'reservation_night' => ReservationNight::class,
        'reservation_action' => 'Lodgekit\Models\ReservationAction',
    ],

];
