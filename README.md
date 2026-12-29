# Lodgekit for Filament

[![Latest Version on Packagist](https://img.shields.io/packagist/v/mantr88/lodgekit.svg?style=flat-square)](https://packagist.org/packages/mantr88/lodgekit)
[![Tests](https://img.shields.io/github/actions/workflow/status/mantr88/lodgekit/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/mantr88/lodgekit/actions/workflows/tests.yml)
[![Code style](https://img.shields.io/github/actions/workflow/status/mantr88/lodgekit/code-style.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/mantr88/lodgekit/actions/workflows/code-style.yml)

A booking engine for small lodging properties (guest houses, mini-hotels) as a Filament panel plugin: room types, units, guests, reservations with check-in and check-out, and a guarantee against double-booking a unit.

![The dashboard with today's arrivals, departures, in-house guests and occupancy](https://raw.githubusercontent.com/mantr88/lodgekit/main/docs/images/dashboard.png)

**[Try the live demo](https://demo.lodgekit.ap-dev.space)**: the login details are on the sign-in page.

- [Requirements](#requirements)
- [Installation](#installation)
- [Registering the plugin](#registering-the-plugin)
- [Plugin options](#plugin-options)
- [Domain overview](#domain-overview)
- [Screenshots](#screenshots)
- [Authorization and policies](#authorization-and-policies)
- [PHP API](#php-api)
- [Pricing](#pricing)
- [Claiming a night without a reservation](#claiming-a-night-without-a-reservation)
- [The model map](#the-model-map)
- [Worked example: photos for room types](#worked-example-photos-for-room-types)
- [Translations](#translations)
- [Demo data](#demo-data)
- [Testing](#testing)

## Requirements

- PHP 8.3+ with the `intl` extension
- Laravel 12 or 13
- Filament 5.12.1+
- A database with unique indexes and transactions: SQLite, MySQL or Postgres. The overbooking guard is tested on all three.

## Installation

```bash
composer require mantr88/lodgekit
php artisan lodgekit:install
```

The install command publishes the config file and the migrations, and offers to run them. You can also do each step yourself:

```bash
php artisan vendor:publish --tag=lodgekit-config
php artisan vendor:publish --tag=lodgekit-migrations
php artisan migrate
```

**Table names must be free.** Lodgekit creates seven tables, without a prefix: `properties`, `room_types`, `units`, `guests`, `reservations`, `reservation_nights` and `reservation_actions`. `guests` and `reservations` are common names, so check your app first.

- `lodgekit:install` checks this before it publishes anything. If a table with one of these names already exists, or your `database/migrations` holds a file ending in the same `create_<table>_table.php`, the command stops, names the tables and publishes nothing. Rename or drop the table (or the migration file), then run it again.
- It lists what it published and what it skipped because the file was already there. A repeated run never duplicates migrations and never overwrites your edited `config/lodgekit.php`.
- A migration counts as Lodgekit's when it carries the line `// Published by mantr88/lodgekit.` under `<?php`. If you published Lodgekit's migrations before that line existed, add it to each of them (or delete them and run the install again); until then the install reports them as a clash.
- The check lives in the install command only. If you publish and migrate by hand (the three commands above), you must make sure the names are free yourself: a clash then shows up as `table "guests" already exists` in the middle of `migrate`, or as a missing column at runtime when your own migration of the same file name was kept instead of Lodgekit's.

## Registering the plugin

Register the plugin in your panel provider:

```php
use Lodgekit\LodgekitPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(LodgekitPlugin::make());
}
```

This adds the property settings page, the room type, unit, guest and reservation resources, the Arrivals, In-house and Departures views, and the dashboard widget. Add Filament's `Dashboard` page to the panel if it does not have one, so the widget has somewhere to show.

**The property is set up by staff, not seeded.** Until it exists, every Lodgekit resource redirects to the property settings page, where staff enter the name, time zone, currency and check-in and check-out hours. The same can be done in code with [`Lodgekit::createProperty()`](#property). The currency cannot change once any reservation exists.

## Plugin options

Every option is fluent and optional:

```php
LodgekitPlugin::make()
    ->navigationGroup('Stays')                  // string, enum or null (default)
    ->arrivals()                                // shown by default; arrivals(false) hides the view
    ->inHouse(false)                            // hide the In-house view
    ->departuresLabel('Leaving today')          // string, Closure or null (the translated default)
    ->dashboardWidgets(false)                   // hide the dashboard widget
    ->touchFriendly()                           // larger close buttons on touch screens (off by default)
    ->fullScreenButton();                       // full screen button in the top bar, needs ->spa() (off by default)
```

| Option                                                                                     | Effect                                                                                           |
| ------------------------------------------------------------------------------------------ | ------------------------------------------------------------------------------------------------ |
| `navigationGroup(string\|UnitEnum\|null $group)`                                           | Puts every Lodgekit navigation item into the group.                                              |
| `arrivals(bool $enabled = true)`, `inHouse(...)`, `departures(...)`                        | Shows or hides a daily operations view. A hidden view has no route and no navigation item.       |
| `arrivalsLabel(string\|Closure\|null $label)`, `inHouseLabel(...)`, `departuresLabel(...)` | Relabels a view in the navigation and as its page title. `null` restores the translated default. |
| `dashboardWidgets(bool $enabled = true)`                                                   | Shows or hides the dashboard widget (arrivals, departures, in-house and tonight's occupancy).    |
| `touchFriendly(bool $condition = true)`                                                    | Larger close buttons of dialogs and notifications on touch screens, panel-wide. Off by default.  |
| `fullScreenButton(bool $condition = true)`                                                 | A full screen button in the top bar, panel-wide, for panels in SPA mode. Off by default.         |

**The full screen button needs `->spa()`** on the panel. A browser leaves full screen on every full page load, and in SPA mode moving between pages keeps the document. Without SPA mode the button is not printed. It is also hidden in browsers that cannot put a page into full screen, such as Safari on an iPhone.

The model map is **not** a plugin option: it lives in the package config, because models are also used outside any panel. See [The model map](#the-model-map).

## Domain overview

Lodgekit uses a fixed vocabulary, defined in [GLOSSARY.md](https://github.com/mantr88/lodgekit/blob/main/GLOSSARY.md). Read it before extending the plugin; the names in the code and in the UI follow it. In short:

- A **property** is the one lodging business. It owns **room types** (a category such as "Double", with a max adults, a max occupancy and a base price), and through them **units** (room 102). A unit can be **withdrawn** from sale.
- A **reservation** commits one **guest** to one specific unit for a continuous range of **nights**. The **arrival date** is the first night; the **departure date** is not a night, so a reservation may start on the day another leaves. A party that takes two units holds two reservations. Reservations are never deleted, only cancelled.
- A reservation has a **status**: pending, confirmed, checked in, checked out, cancelled or no-show. The status changes only through a **reservation action** (Confirm, Check-in, Check-out, Cancel, Mark no-show, Reopen, Undo check-out), and every action is kept in the **action history**.
- Money is stored as integer minor units in the property's single currency ([ADR-0004](https://github.com/mantr88/lodgekit/blob/main/docs/adr/0004-money-as-integer-minor-units.md)).
- The overbooking guard is a database guarantee, not only a check: see [ADR-0003](https://github.com/mantr88/lodgekit/blob/main/docs/adr/0003-overbooking-guard-via-night-rows.md). Why a reservation always names a unit: [ADR-0001](https://github.com/mantr88/lodgekit/blob/main/docs/adr/0001-reservation-always-names-a-unit.md).

"Today" is always a date in the property's time zone.

## Screenshots

Taken from the data that `php artisan lodgekit:demo` creates.

**Reservations**

![The reservations list with status badges and totals](https://raw.githubusercontent.com/mantr88/lodgekit/main/docs/images/reservations.png)

**Arrivals**, with an overdue arrival flagged

![The Arrivals view](https://raw.githubusercontent.com/mantr88/lodgekit/main/docs/images/arrivals.png)

**A reservation**, with its stay, nightly rate, the actions that may be performed now, and the action history

![A checked-in reservation with its action history](https://raw.githubusercontent.com/mantr88/lodgekit/main/docs/images/reservation.png)

## Authorization and policies

Lodgekit defines **no roles**. What staff may do is decided by the policies of your application. Register a policy for a Lodgekit model like any other:

```php
use Illuminate\Support\Facades\Gate;
use Lodgekit\Models\Reservation;

Gate::policy(Reservation::class, ReservationPolicy::class);
```

The resources follow Filament's usual policy methods (`viewAny`, `view`, `create`, `update`, `delete`, `deleteAny`). A model without a policy is open to every user who can access the panel. A policy registered for a Lodgekit class also covers a [replacement](#the-model-map) that extends it.

How each part of the plugin uses them:

| Where                                                                      | Decided by                                                                          |
| -------------------------------------------------------------------------- | ----------------------------------------------------------------------------------- |
| Property settings page                                                     | `update` on the property, when your application has a policy for it; otherwise open |
| Room types, units, guests, reservations                                    | The matching model policy                                                           |
| Arrivals, In-house, Departures                                             | `viewAny` and `view` of the reservation policy                                      |
| Dashboard widget                                                           | `viewAny` of the reservation policy                                                 |
| Reservation actions, withdrawing and restoring a unit, anonymising a guest | `update` on the record                                                              |

Some rules hold whatever your policy says, because they come from the domain:

- A reservation can never be deleted from the panel, even if the policy allows `delete`; staff cancel it.
- The Arrivals, In-house and Departures views never create or delete reservations.
- An anonymised guest can never be edited.
- A reservation action that the domain does not allow in the current status is not offered, and is refused if forced.

## PHP API

The public entry point is the `Lodgekit\Lodgekit` class. It works inside and outside the panel (controllers, jobs, console commands). Dates are `Y-m-d` strings (the availability and quote services also take a `DateTimeInterface`) and are read in the property's time zone. Amounts are integers in minor units (`15000` is 150.00 UAH).

### Property

```php
use Lodgekit\Lodgekit;

Lodgekit::hasProperty();           // bool
Lodgekit::findProperty();          // ?Property
Lodgekit::property();              // Property, or throws PropertyNotConfigured

Lodgekit::createProperty([
    'name' => 'Villa Rosa',
    'address' => 'Shevchenka St 12, Lviv',
    'timezone' => 'Europe/Kyiv',
    'currency' => 'UAH',
    'check_in_hour' => 14,
    'check_out_hour' => 12,
]);                                // throws ValidationException or PropertyAlreadyConfigured

Lodgekit::updateProperty(['name' => 'Villa Blanca']);   // omitted attributes keep their value
```

### Availability, occupancy and quotes

```php
$availability = Lodgekit::availability();

$availability->isUnitFree($unit, '2027-07-10', '2027-07-14');                  // bool
$availability->isUnitFree($unit, '2027-07-10', '2027-07-14', ignore: $reservation);

// Units of a room type that are free and fit the party, never withdrawn ones
$availability->freeUnits($roomType, '2027-07-10', '2027-07-14', adults: 2, children: 1);

$occupancy = $availability->occupancy('2027-07-10');   // units not withdrawn that are occupied
$occupancy->occupied;                                  // 4
$occupancy->sellable;                                  // 6
$occupancy->percentage();                              // 67, or null when no unit is on sale

// Base price times nights, in the property's currency
$total = Lodgekit::quote()->quote($roomType, '2027-07-10', '2027-07-14');   // Money
$total->minorUnits;     // 60000
$total->display();      // "600.00"
$total->formatted();    // "UAH 600.00" (formatted for the application locale)

// The party size is optional; it matters only to an extension that prices by it
Lodgekit::quote()->quote($roomType, '2027-07-10', '2027-07-14', adults: 2, children: 1);
```

`$unit` and `$roomType` accept a model or an id. A departure date that is not after the arrival date throws `InvalidArgumentException`. An extension may [price a stay differently](#pricing).

### Reservations

```php
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Exceptions\UnitNotAvailable;

try {
    $reservation = Lodgekit::createReservation([
        'unit_id' => $unit->id,            // or 'unit' => $unit
        'guest_id' => $guest->id,          // or 'guest' => $guest
        'arrival_date' => '2027-07-10',
        'departure_date' => '2027-07-14',
        'adults' => 2,
        'children' => 1,
        'nightly_rate' => 15000,           // optional, a whole number of minor units (150.00); defaults to the room type's base price
        'status' => ReservationStatus::Pending,   // optional: Pending or Confirmed (default)
    ], createdBy: $user);                  // optional
} catch (UnitNotAvailable $e) {
    // A ValidationException: the message names the conflicting reservation's Reference and nights
}

$reservation->reference;   // "B4MR7S", the short code shown to the guest
$reservation->nights;      // 4
$reservation->total;       // 60000

Lodgekit::findReservation('b4m-r7s');   // finds by Reference, ignoring case, spaces and hyphens

// Edit guest, unit, dates, party size or nightly rate through the same guard
Lodgekit::updateReservation($reservation, ['departure_date' => '2027-07-15']);
```

`nightly_rate` is a whole number of minor units; a decimal such as `'1234.56'` is refused with a validation error instead of being rounded down.

The Reference and the status never change in `updateReservation()`. Statuses move only through actions:

```php
$actions = Lodgekit::reservationActions();

$actions->allowed($reservation);                          // list<ReservationActionType>
$actions->can($reservation, ReservationActionType::CheckIn);   // bool

Lodgekit::performReservationAction($reservation, ReservationActionType::CheckIn, $staffMember);
```

The staff member is optional: an action performed outside the panel, such as in a console command, names no one in the action history. Actions throw `ReservationActionNotAllowed` when the current status does not permit them, and `UnitNotAvailable` when Reopen, Undo check-out or an early check-in would claim nights that someone else holds.

All of these resolve model classes through [the model map](#the-model-map), so they return your replacements.

## Pricing

A reservation's total is its nightly rate times its nights, and a quote is the room type's base price times the nights. A package that extends Lodgekit can price them differently by binding its own `Lodgekit\Contracts\ReservationPricing` in a service provider, without replacing any model:

```php
use Lodgekit\Contracts\ReservationPricing;

$this->app->scoped(ReservationPricing::class, CustomPricing::class);
```

Bind it with `scoped()`, not `singleton()`: what your `load()` read must not outlive the request. Under Octane and in queue workers a singleton lives on into the next request or job and would answer with stale totals, while a scoped instance is dropped after each one.

| Method                                                             | Lodgekit asks it                                                        |
| ------------------------------------------------------------------ | ----------------------------------------------------------------------- |
| `total($reservation)`                                              | for every total: `$reservation->total`, the lists and the view page     |
| `load($reservations)`                                              | before a list asks for its totals, to read what they need in one go     |
| `quote($roomType, $arrival, $departure, $adults, $children)`       | for `Lodgekit::quote()`; `$adults` is `null` when the caller gave none  |
| `reservationSaved($change)`                                        | after a reservation is created, edited or acted on                      |

All amounts are integers in minor units. `reservationSaved()` runs in the same transaction as the change: if it throws, nothing is saved. A deadlock reruns the transaction, so keep its side effects in the database. It receives a `Lodgekit\ReservationChange`:

- `before` and `after`: the reservation before the change (`null` on creation) and after it.
- `action`: the reservation action, or `null` for a creation or an edit. `isCreation()` and `isEdit()` tell these two apart. An early check-out is the Check-out action with an earlier departure date in `after`, not an edit; Undo check-out is an action of its own.
- `attributes`: what the caller passed to `createReservation()` or `updateReservation()`, including keys Lodgekit does not know. It is empty for an action. The panel's forms pass Lodgekit's own fields and those of the [pricing section](#the-pricing-section).

If your own code lists reservations and shows their totals, call `Lodgekit::pricing()->load($reservations)` first. Why a contract rather than the model map: [ADR-0015](https://github.com/mantr88/lodgekit/blob/main/docs/adr/0015-pricing-through-a-contract-not-the-model-map.md).

### The pricing section

The pricing section of the reservation form and view can be replaced too, without replacing the resource. Bind your own `Lodgekit\Contracts\ReservationPricingSection` in a service provider:

```php
use Lodgekit\Contracts\ReservationPricingSection;

$this->app->singleton(ReservationPricingSection::class, CustomPricingSection::class);
```

`form()` returns the section of the create and edit form, `infolist()` the section of the view page. To replace only one of them, extend `Lodgekit\Filament\NightlyRatePricingSection` and override that method. The same sections appear when you open `ReservationResource::form()` or `ReservationResource::infolist()` in a modal on a page of your own, where creating and editing must still go through `createReservation()` and `updateReservation()`.

In a modal, wrap those calls in `ReservationResource::withFormErrors()` and give it the state path of the modal's form. A refusal then appears at its field, whether the unit was taken a moment earlier or your pricing threw a `ValidationException` keyed by the name of one of your fields. Without the wrapper staff see no message.

```php
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Lodgekit\Filament\Resources\ReservationResource;
use Lodgekit\Lodgekit;
use Lodgekit\Models\Reservation;

CreateAction::make()
    ->model(ReservationResource::getModel())
    ->schema(fn (Schema $schema): Schema => ReservationResource::form($schema))
    ->using(fn (Action $action, array $data): Model => ReservationResource::withFormErrors(
        fn (): Model => Lodgekit::createReservation($data, auth()->user()),
        "mountedActions.{$action->getNestingIndex()}.data",
    ));

EditAction::make()
    ->record($reservation)
    ->schema(fn (Schema $schema): Schema => ReservationResource::form($schema))
    ->using(fn (Action $action, Reservation $record, array $data): Model => ReservationResource::withFormErrors(
        fn (): Model => Lodgekit::updateReservation($record, $data),
        "mountedActions.{$action->getNestingIndex()}.data",
    ));
```

In the form:

- The fields of your section reach `reservationSaved()` in `attributes`. They are validated like any other field, so a `required()` one makes staff decide something before saving.
- `Get` reads `room_type_id`, `unit_id`, `arrival_date`, `departure_date`, `adults` and `children`, and the section is rendered again when any of them changes.
- The form is filled from the reservation's own attributes. A field that holds data of your own fills itself, for example with `afterStateHydrated()`.
- When the room type changes, the form sets `nightly_rate` to its base price. A section without that field books new reservations at the base price and keeps the rate of existing ones.

## Claiming a night without a reservation

A package that extends Lodgekit can take a unit's night for a purpose of its own, such as maintenance. A claimed night and a reservation refuse each other, because both are rows of `reservation_nights`, where a unit and a night are unique.

Lodgekit ships `reservation_id` as not null, so the extension makes it nullable in its own migration. That migration must run after Lodgekit's published ones:

```php
Schema::table('reservation_nights', function (Blueprint $table): void {
    $table->unsignedBigInteger('reservation_id')->nullable()->change();
});
```

Then it inserts one row per night, with `unit_id` and `night`. A unique violation means the night is taken:

```php
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Lodgekit\ModelMap;

$nightModel = ModelMap::resolve('reservation_night');

try {
    DB::transaction(fn () => $nightModel::query()->insert([
        ['unit_id' => $unit->id, 'night' => '2027-07-10'],
        ['unit_id' => $unit->id, 'night' => '2027-07-11'],
    ]), attempts: 5);
} catch (UniqueConstraintViolationException) {
    // One of the nights is taken, so none was claimed
}
```

- Write `night` as a `Y-m-d` string with `insert()`, in ascending order. `create()` would store a time too on SQLite, and such a row does not collide with a reservation's night.
- The unit is not free on a claimed night, and a refused reservation or reservation action names the nights. The unit cannot be deleted while it has one. Occupancy counts reservations only.
- To release a night, delete your row. Rows with a `reservation_id` belong to Lodgekit.

## The model map

Every Lodgekit model can be replaced by a class that **extends** it, to add fields, relations or behaviour. The map is in `config/lodgekit.php` (publish it with `lodgekit:install` or `--tag=lodgekit-config`):

```php
'models' => [
    'property' => Lodgekit\Models\Property::class,
    'room_type' => Lodgekit\Models\RoomType::class,
    'unit' => Lodgekit\Models\Unit::class,
    'guest' => Lodgekit\Models\Guest::class,
    'reservation' => Lodgekit\Models\Reservation::class,
    'reservation_night' => Lodgekit\Models\ReservationNight::class,
    'reservation_action' => Lodgekit\Models\ReservationAction::class,
],
```

- You may list only the models you replace; the others keep their defaults.
- A replacement that does not extend the model it replaces throws `InvalidModelReplacement`, so the domain rules of the original keep applying.
- Lodgekit resolves classes through the map everywhere: relations, the Filament resources, the services, the factories and the demo command. The map lives in the config rather than on the plugin because models are used outside the panel too ([ADR-0002](https://github.com/mantr88/lodgekit/blob/main/docs/adr/0002-model-map-in-package-config.md)).
- The tables stay as Lodgekit created them. Add your own columns with your own migration, and keep the table name.
- Override `validationRules()` on a replacement to add rules: `Lodgekit::createProperty()` and `updateProperty()` use the rules of the replacement.
- The panel's resources show Lodgekit's own fields only. They have no hook for extra form fields, so a field you add is edited through a resource of your own (see the example below) or through code.

## Worked example: photos for room types

The free edition has no photos; they arrive with the booking widget in a later edition. Until then you can add them to room types yourself by replacing the room type model. The steps: a column, a subclass, a line in the config, and a place to edit the photos.

**1. A migration for your own column**

```php
Schema::table('room_types', function (Blueprint $table): void {
    $table->json('photos')->nullable();
});
```

**2. A model that extends Lodgekit's room type**

```php
namespace App\Models;

use Lodgekit\Models\RoomType as LodgekitRoomType;

class RoomType extends LodgekitRoomType
{
    protected $fillable = [
        'name',
        'max_adults',
        'max_occupancy',
        'base_price',
        'photos',
    ];

    protected function casts(): array
    {
        return [...parent::casts(), 'photos' => 'array'];
    }

    public static function validationRules(): array
    {
        return [
            ...parent::validationRules(),
            'photos' => ['nullable', 'array'],
            'photos.*' => ['string'],
        ];
    }
}
```

**3. Put it in the model map** in `config/lodgekit.php`:

```php
'models' => [
    'room_type' => App\Models\RoomType::class,
],
```

From now on every relation and service hands out your class. Units return it from `$unit->roomType`, reservations from `$reservation->roomType`, and the availability service returns units whose room type has photos:

```php
$unit = Lodgekit::availability()
    ->freeUnits($roomType, '2027-07-10', '2027-07-14', adults: 2)
    ->first();

$unit->roomType->photos;   // ['room-types/double-1.jpg', 'room-types/double-2.jpg']
```

`RoomType::factory()` creates your class too, so seeders and tests need no change.

**4. A place to edit the photos.** Room types in the Lodgekit panel keep their own form, so give the photos a small resource of your own over the same model. It resolves the model through the map and uses its own slug, so it does not clash with Lodgekit's resource:

```php
namespace App\Filament\Resources;

use App\Filament\Resources\RoomTypePhotoResource\Pages;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Lodgekit\LodgekitPlugin;
use Lodgekit\ModelMap;

class RoomTypePhotoResource extends Resource
{
    protected static ?string $slug = 'room-type-photos';

    // The default label comes from the model name ("Room Types") and would sit next to Lodgekit's own item
    protected static ?string $navigationLabel = 'Room type photos';

    public static function getModel(): string
    {
        return ModelMap::resolve('room_type');
    }

    public static function getNavigationGroup(): string | \UnitEnum | null
    {
        return LodgekitPlugin::get()->getNavigationGroup();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            FileUpload::make('photos')
                ->multiple()
                ->image()
                ->reorderable()
                ->disk('public')
                ->visibility('public')
                ->directory('room-types'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name'),
                ImageColumn::make('photos')->stacked(),
            ])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListRoomTypePhotos::route('/'),
            'edit' => Pages\EditRoomTypePhotos::route('/{record}/edit'),
        ];
    }
}
```

The resource has no create page, so staff cannot add room types here; they keep doing that in Lodgekit's own resource. The two pages, in `App\Filament\Resources\RoomTypePhotoResource\Pages`, are the usual Filament ones (`ListRecords` and `EditRecord` with `protected static string $resource = RoomTypePhotoResource::class;`). Register the resource in your panel next to the plugin: `->resources([RoomTypePhotoResource::class])`. The example names the `public` disk on `FileUpload` because the default disk follows `FILESYSTEM_DISK`, which is `local` (private) in a new Laravel app. Run `php artisan storage:link` so the files on the `public` disk can be served. The resource also sets its own `$navigationLabel`: the default comes from the model name ("Room Types") and would sit in the sidebar next to Lodgekit's "Room types"; set `$modelLabel` too if you want the page titles to match.

## Translations

Every string in the UI goes through the `lodgekit::` namespace, in English and Ukrainian. The language follows `app()->getLocale()`.

To change a string, publish the translations and edit the copy in `lang/vendor/lodgekit/`:

```bash
php artisan vendor:publish --tag=lodgekit-translations
```

Keys are grouped by file: `property`, `room_type`, `unit`, `guest`, `reservation`, `daily_operations`, `dashboard` and `demo`. Edit values, not keys: the code asks for the keys by name. To add a language, copy `lang/vendor/lodgekit/en` to a new locale folder and translate it. To rename only the Arrivals, In-house or Departures views, use the [plugin options](#plugin-options) instead.

Validation messages that come from Laravel itself, such as "The guest field is required.", are not part of this package, and a new Laravel app ships them in English only. For a panel in another language, install that language's files, for example with [laravel-lang/lang](https://github.com/Laravel-Lang/lang):

```bash
composer require --dev laravel-lang/lang
php artisan lang:add uk
```

## Demo data

```bash
php artisan lodgekit:demo [--force]
```

Fills an install with a property, room types, units, guests and reservations around today (arrivals, in-house, departures, overdue, cancelled), for a demo panel or screenshots. The reservations are created through the public PHP API, so they obey the overbooking guard and leave a real action history. Without `--force` the command refuses to run if reservations already exist.

## Testing

```bash
composer test      # Pest
composer analyse   # PHPStan
composer test:lint # Pint
```

## Changelog

See [CHANGELOG](https://github.com/mantr88/lodgekit/blob/main/CHANGELOG.md).

## Contributing

See [CONTRIBUTING](https://github.com/mantr88/lodgekit/blob/main/.github/CONTRIBUTING.md). Domain vocabulary is defined in [GLOSSARY.md](https://github.com/mantr88/lodgekit/blob/main/GLOSSARY.md); architectural decisions live in [docs/adr](https://github.com/mantr88/lodgekit/tree/main/docs/adr).

## Security Vulnerabilities

See [our security policy](https://github.com/mantr88/lodgekit/blob/main/.github/SECURITY.md).

## License

The MIT License (MIT). See [License File](https://github.com/mantr88/lodgekit/blob/main/LICENSE.md).
