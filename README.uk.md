# Lodgekit для Filament

[![Latest Version on Packagist](https://img.shields.io/packagist/v/mantr88/lodgekit.svg?style=flat-square)](https://packagist.org/packages/mantr88/lodgekit)
[![Tests](https://img.shields.io/github/actions/workflow/status/mantr88/lodgekit/tests.yml?branch=main&label=tests&style=flat-square)](https://github.com/mantr88/lodgekit/actions/workflows/tests.yml)
[![Code style](https://img.shields.io/github/actions/workflow/status/mantr88/lodgekit/code-style.yml?branch=main&label=code%20style&style=flat-square)](https://github.com/mantr88/lodgekit/actions/workflows/code-style.yml)

Рушій бронювання для невеликих закладів розміщення (гостьових будинків, міні-готелів) у вигляді плагіна для панелі Filament: типи номерів, юніти, гості, бронювання із заселенням і виселенням та гарантія від подвійного бронювання юніта.

![Дашборд із сьогоднішніми заїздами, виїздами, проживаючими гостями та завантаженням](docs/images/dashboard.png)

**[Спробувати демо](https://demo.lodgekit.ap-dev.space)**: дані для входу вказані на сторінці логіну.

- [Вимоги](#вимоги)
- [Встановлення](#встановлення)
- [Реєстрація плагіна](#реєстрація-плагіна)
- [Опції плагіна](#опції-плагіна)
- [Огляд предметної області](#огляд-предметної-області)
- [Скріншоти](#скріншоти)
- [Авторизація та політики](#авторизація-та-політики)
- [PHP API](#php-api)
- [Ціноутворення](#ціноутворення)
- [Зайняття ночі без бронювання](#зайняття-ночі-без-бронювання)
- [Мапа моделей](#мапа-моделей)
- [Приклад: фото для типів номерів](#приклад-фото-для-типів-номерів)
- [Переклади](#переклади)
- [Демо-дані](#демо-дані)
- [Тестування](#тестування)

## Вимоги

- PHP 8.3+ з розширенням `intl`
- Laravel 12 або 13
- Filament 5.12.1+
- База даних з унікальними індексами та транзакціями: SQLite, MySQL або Postgres. Захист від овербукінгу протестовано на всіх трьох.

## Встановлення

```bash
composer require mantr88/lodgekit
php artisan lodgekit:install
```

Команда встановлення публікує файл конфігурації та міграції й пропонує їх виконати. Кожен крок можна виконати й вручну:

```bash
php artisan vendor:publish --tag=lodgekit-config
php artisan vendor:publish --tag=lodgekit-migrations
php artisan migrate
```

**Назви таблиць мають бути вільними.** Lodgekit створює сім таблиць без префікса: `properties`, `room_types`, `units`, `guests`, `reservations`, `reservation_nights` і `reservation_actions`. `guests` та `reservations` — поширені назви, тож спершу перевірте свій застосунок.

- `lodgekit:install` перевіряє це, перш ніж щось опублікувати. Якщо таблиця з однією з цих назв уже існує або в `database/migrations` є файл, що закінчується тим самим `create_<table>_table.php`, команда зупиняється, називає таблиці й нічого не публікує. Перейменуйте чи видаліть таблицю (або файл міграції) і запустіть команду знову.
- Вона виводить, що опублікувала, а що пропустила, бо файл уже був. Повторний запуск не дублює міграції й не перезаписує відредагований `config/lodgekit.php`.
- Міграція вважається міграцією Lodgekit, якщо під `<?php` у ній є рядок `// Published by mantr88/lodgekit.`. Якщо ви публікували міграції Lodgekit до появи цього рядка, додайте його в кожну з них (або видаліть їх і запустіть встановлення знову); доти команда вважатиме їх конфліктом.
- Перевірка є лише в команді встановлення. Якщо ви публікуєте й мігруєте вручну (три команди вище), вільність назв треба перевірити самому: конфлікт проявиться як `table "guests" already exists` посеред `migrate` або як відсутня колонка під час роботи, коли замість міграції Lodgekit лишилася ваша з тією ж назвою файлу.

## Реєстрація плагіна

Зареєструйте плагін у провайдері вашої панелі:

```php
use Lodgekit\LodgekitPlugin;

public function panel(Panel $panel): Panel
{
    return $panel
        // ...
        ->plugin(LodgekitPlugin::make());
}
```

Це додає сторінку налаштувань закладу, ресурси типів номерів, юнітів, гостей і бронювань, розділи «Заїзди», «Проживають» і «Виїзди», а також віджет для дашборду. Додайте до панелі сторінку `Dashboard` від Filament, якщо її там немає, щоб віджету було де відображатися.

**Заклад налаштовує персонал, а не сидер.** Доки закладу не існує, кожен ресурс Lodgekit перенаправляє на сторінку налаштувань закладу, де персонал вводить назву, часовий пояс, валюту та години заселення й виселення. Те саме можна зробити з коду через [`Lodgekit::createProperty()`](#заклад-розміщення). Валюту не можна змінити, щойно з'явилося хоча б одне бронювання.

## Опції плагіна

Кожна опція є fluent-методом і не є обов'язковою:

```php
LodgekitPlugin::make()
    ->navigationGroup('Stays')                  // рядок, enum або null (за замовчуванням)
    ->arrivals()                                // показується за замовчуванням; arrivals(false) ховає розділ
    ->inHouse(false)                            // сховати розділ «Проживають»
    ->departuresLabel('Leaving today')          // рядок, Closure або null (переклад за замовчуванням)
    ->dashboardWidgets(false)                   // сховати віджет дашборду
    ->touchFriendly()                           // більші кнопки закриття на сенсорних екранах (вимкнено за замовчуванням)
    ->fullScreenButton();                       // кнопка «На весь екран» у верхній панелі, потребує ->spa() (вимкнено за замовчуванням)
```

| Опція                                                                                      | Дія                                                                                                       |
| ------------------------------------------------------------------------------------------ | --------------------------------------------------------------------------------------------------------- |
| `navigationGroup(string\|UnitEnum\|null $group)`                                           | Поміщає всі пункти навігації Lodgekit до групи.                                                           |
| `arrivals(bool $enabled = true)`, `inHouse(...)`, `departures(...)`                        | Показує або ховає розділ щоденних операцій. Прихований розділ не має ні маршруту, ні пункту навігації.   |
| `arrivalsLabel(string\|Closure\|null $label)`, `inHouseLabel(...)`, `departuresLabel(...)` | Перейменовує розділ у навігації та в заголовку сторінки. `null` повертає переклад за замовчуванням.       |
| `dashboardWidgets(bool $enabled = true)`                                                   | Показує або ховає віджет дашборду (заїзди, виїзди, проживаючі та завантаження на сьогоднішню ніч).        |
| `touchFriendly(bool $condition = true)`                                                    | Більші кнопки закриття діалогів і сповіщень на сенсорних екранах, на всій панелі. Вимкнено за замовчуванням. |
| `fullScreenButton(bool $condition = true)`                                                 | Кнопка «На весь екран» у верхній панелі, на всій панелі, для панелей у SPA-режимі. Вимкнено за замовчуванням. |

**Кнопка «На весь екран» потребує `->spa()`** на панелі. Браузер виходить із повноекранного режиму при кожному повному завантаженні сторінки, а в SPA-режимі перехід між сторінками зберігає документ. Без SPA-режиму кнопка не виводиться. Вона також прихована в браузерах, які не вміють розгортати сторінку на весь екран, як-от Safari на iPhone.

Мапа моделей **не** є опцією плагіна: вона міститься в конфігурації пакета, адже моделі використовуються й поза будь-якою панеллю. Див. [Мапа моделей](#мапа-моделей).

## Огляд предметної області

Lodgekit використовує фіксований словник, визначений у [GLOSSARY.md](GLOSSARY.md). Прочитайте його, перш ніж розширювати плагін: назви в коді та в інтерфейсі йому відповідають. Коротко:

- **Заклад розміщення** (property) — єдиний заклад, яким ви керуєте. Йому належать **типи номерів** (room types; категорія на кшталт «Двомісний» з максимальною кількістю дорослих, максимальною місткістю та базовою ціною), а через них — **юніти** (units; наприклад, кімната 102). Юніт можна **вивести з продажу**.
- **Бронювання** закріплює одного **гостя** за одним конкретним юнітом на безперервний діапазон **ночей**. **Дата заїзду** — це перша ніч; **дата виїзду** ніччю не є, тому бронювання може починатися в день, коли виїжджає інше. Компанія, що займає два юніти, має два бронювання. Бронювання ніколи не видаляються, лише скасовуються.
- Бронювання має **статус**: очікує, підтверджено, заселено, виселено, скасовано або неприбуття. Статус змінюється лише через **дію з бронюванням** (Підтвердити, Заселити, Виселити, Скасувати, Позначити неприбуття, Відновити, Скасувати виселення), і кожна дія зберігається в **історії дій**.
- Гроші зберігаються як цілі числа в мінорних одиницях єдиної валюти закладу ([ADR-0004](docs/adr/0004-money-as-integer-minor-units.md)).
- Захист від овербукінгу — це гарантія на рівні бази даних, а не лише перевірка: див. [ADR-0003](docs/adr/0003-overbooking-guard-via-night-rows.md). Чому бронювання завжди вказує конкретний юніт: [ADR-0001](docs/adr/0001-reservation-always-names-a-unit.md).

«Сьогодні» — це завжди дата в часовому поясі закладу.

## Скріншоти

Зроблено на даних, які створює `php artisan lodgekit:demo`.

**Бронювання**

![Список бронювань зі статусами та сумами](docs/images/reservations.png)

**Заїзди**, із позначеним простроченим заїздом

![Розділ «Заїзди»](docs/images/arrivals.png)

**Бронювання**: проживання, ціна за ніч, дії, які можна виконати зараз, та історія дій

![Заселене бронювання з історією дій](docs/images/reservation.png)

## Авторизація та політики

Lodgekit **не визначає ролей**. Що саме може робити персонал, вирішують політики вашого застосунку. Реєструйте політику для моделі Lodgekit так само, як для будь-якої іншої:

```php
use Illuminate\Support\Facades\Gate;
use Lodgekit\Models\Reservation;

Gate::policy(Reservation::class, ReservationPolicy::class);
```

Ресурси використовують звичні методи політик Filament (`viewAny`, `view`, `create`, `update`, `delete`, `deleteAny`). Модель без політики відкрита для кожного користувача, який має доступ до панелі. Політика, зареєстрована для класу Lodgekit, поширюється й на його [заміну](#мапа-моделей), що розширює цей клас.

Як кожна частина плагіна їх використовує:

| Де                                                                              | Що вирішує                                                                                  |
| ------------------------------------------------------------------------------- | ------------------------------------------------------------------------------------------- |
| Сторінка налаштувань закладу                                                    | `update` для закладу, якщо у вашому застосунку є політика для нього; інакше — відкрито       |
| Типи номерів, юніти, гості, бронювання                                          | Політика відповідної моделі                                                                 |
| «Заїзди», «Проживають», «Виїзди»                                                | `viewAny` і `view` політики бронювання                                                      |
| Віджет дашборду                                                                 | `viewAny` політики бронювання                                                               |
| Дії з бронюванням, виведення юніта з продажу та його повернення, анонімізація гостя | `update` для запису                                                                      |

Деякі правила діють незалежно від вашої політики, бо випливають із предметної області:

- Бронювання ніколи не можна видалити з панелі, навіть якщо політика дозволяє `delete`; персонал його скасовує.
- Розділи «Заїзди», «Проживають» і «Виїзди» ніколи не створюють і не видаляють бронювання.
- Анонімізованого гостя ніколи не можна редагувати.
- Дія з бронюванням, яку предметна область не дозволяє в поточному статусі, не пропонується, а при примусовому виклику — відхиляється.

## PHP API

Публічна точка входу — клас `Lodgekit\Lodgekit`. Він працює як у панелі, так і поза нею (контролери, джоби, консольні команди). Дати — це рядки у форматі `Y-m-d` (сервіси доступності та розрахунку вартості також приймають `DateTimeInterface`), що читаються в часовому поясі закладу. Суми — цілі числа в мінорних одиницях (`15000` — це 150,00 UAH).

### Заклад розміщення

```php
use Lodgekit\Lodgekit;

Lodgekit::hasProperty();           // bool
Lodgekit::findProperty();          // ?Property
Lodgekit::property();              // Property, або викидає PropertyNotConfigured

Lodgekit::createProperty([
    'name' => 'Villa Rosa',
    'address' => 'Shevchenka St 12, Lviv',
    'timezone' => 'Europe/Kyiv',
    'currency' => 'UAH',
    'check_in_hour' => 14,
    'check_out_hour' => 12,
]);                                // викидає ValidationException або PropertyAlreadyConfigured

Lodgekit::updateProperty(['name' => 'Villa Blanca']);   // пропущені атрибути зберігають своє значення
```

### Доступність, завантаження і розрахунок вартості

```php
$availability = Lodgekit::availability();

$availability->isUnitFree($unit, '2027-07-10', '2027-07-14');                  // bool
$availability->isUnitFree($unit, '2027-07-10', '2027-07-14', ignore: $reservation);

// Юніти типу, які вільні та підходять компанії, виведених з продажу немає
$availability->freeUnits($roomType, '2027-07-10', '2027-07-14', adults: 2, children: 1);

$occupancy = $availability->occupancy('2027-07-10');   // юніти, не виведені з продажу, що зайняті
$occupancy->occupied;                                  // 4
$occupancy->sellable;                                  // 6
$occupancy->percentage();                              // 67, або null, якщо жоден юніт не в продажу

// Базова ціна, помножена на кількість ночей, у валюті закладу
$total = Lodgekit::quote()->quote($roomType, '2027-07-10', '2027-07-14');   // Money
$total->minorUnits;     // 60000
$total->display();      // "600.00"
$total->formatted();    // "UAH 600.00" (форматується відповідно до локалі застосунку)

// Кількість осіб необов'язкова; вона важлива лише для розширення, що враховує її в ціні
Lodgekit::quote()->quote($roomType, '2027-07-10', '2027-07-14', adults: 2, children: 1);
```

`$unit` і `$roomType` приймають модель або id. Дата виїзду, не пізніша за дату заїзду, викидає `InvalidArgumentException`. Розширення може [рахувати вартість проживання інакше](#ціноутворення).

### Бронювання

```php
use Lodgekit\Enums\ReservationActionType;
use Lodgekit\Enums\ReservationStatus;
use Lodgekit\Exceptions\UnitNotAvailable;

try {
    $reservation = Lodgekit::createReservation([
        'unit_id' => $unit->id,            // або 'unit' => $unit
        'guest_id' => $guest->id,          // або 'guest' => $guest
        'arrival_date' => '2027-07-10',
        'departure_date' => '2027-07-14',
        'adults' => 2,
        'children' => 1,
        'nightly_rate' => 15000,           // необов'язково, ціле число в мінімальних одиницях (150,00); за замовчуванням — базова ціна типу номера
        'status' => ReservationStatus::Pending,   // необов'язково: Pending або Confirmed (за замовчуванням)
    ], createdBy: $user);                  // необов'язково
} catch (UnitNotAvailable $e) {
    // ValidationException: повідомлення називає Референс і ночі конфліктного бронювання
}

$reservation->reference;   // "B4MR7S", короткий код, який бачить гість
$reservation->nights;      // 4
$reservation->total;       // 60000

Lodgekit::findReservation('b4m-r7s');   // шукає за Референсом, ігноруючи регістр, пробіли та дефіси

// Змінити гостя, юніт, дати, кількість осіб або ціну за ніч через той самий захист
Lodgekit::updateReservation($reservation, ['departure_date' => '2027-07-15']);
```

`nightly_rate` — ціле число в мінімальних одиницях; десяткове значення на кшталт `'1234.56'` відхиляється помилкою валідації, а не округлюється вниз.

Референс і статус ніколи не змінюються в `updateReservation()`. Статуси змінюються лише через дії:

```php
$actions = Lodgekit::reservationActions();

$actions->allowed($reservation);                          // list<ReservationActionType>
$actions->can($reservation, ReservationActionType::CheckIn);   // bool

Lodgekit::performReservationAction($reservation, ReservationActionType::CheckIn, $staffMember);
```

Співробітник необов'язковий: дія, виконана поза панеллю, наприклад у консольній команді, нікого не вказує в історії дій. Дії викидають `ReservationActionNotAllowed`, коли поточний статус їх не дозволяє, і `UnitNotAvailable`, коли «Відновити», «Скасувати виселення» або раннє заселення займають ночі, які вже утримує хтось інший.

Усі ці методи визначають класи моделей через [мапу моделей](#мапа-моделей), тож повертають ваші заміни.

## Ціноутворення

Сума бронювання — це ціна за ніч, помножена на кількість ночей, а розрахунок вартості — базова ціна типу номера, помножена на кількість ночей. Пакет, що розширює Lodgekit, може рахувати їх інакше: для цього він прив'язує власну реалізацію `Lodgekit\Contracts\ReservationPricing` у сервіс-провайдері, не замінюючи жодної моделі:

```php
use Lodgekit\Contracts\ReservationPricing;

$this->app->scoped(ReservationPricing::class, CustomPricing::class);
```

Прив'язуйте через `scoped()`, а не `singleton()`: те, що прочитав ваш `load()`, не повинно пережити запит. В Octane та у воркерах черги singleton доживає до наступного запиту чи джоби й віддавав би застарілі суми, а scoped-екземпляр відкидається після кожного з них.

| Метод                                                              | Коли Lodgekit його викликає                                                      |
| ------------------------------------------------------------------ | -------------------------------------------------------------------------------- |
| `total($reservation)`                                              | для кожної суми: `$reservation->total`, списки та сторінка перегляду             |
| `load($reservations)`                                              | перш ніж список запитає свої суми, щоб прочитати все потрібне за один раз        |
| `quote($roomType, $arrival, $departure, $adults, $children)`       | для `Lodgekit::quote()`; `$adults` дорівнює `null`, якщо його не передали        |
| `reservationSaved($change)`                                        | після створення бронювання, його редагування або дії з ним                       |

Усі суми — цілі числа в мінорних одиницях. `reservationSaved()` виконується в тій самій транзакції, що й зміна: якщо він викидає виняток, не зберігається нічого. Після deadlock транзакція виконується повторно, тому всі його побічні ефекти мають залишатися в базі даних. Метод отримує `Lodgekit\ReservationChange`:

- `before` і `after`: бронювання до зміни (`null` під час створення) та після неї.
- `action`: дія з бронюванням або `null` для створення чи редагування. Ці два випадки розрізняють `isCreation()` та `isEdit()`. Ранній виїзд — це дія «Виселити» з ранішою датою виїзду в `after`, а не редагування; «Скасувати виселення» — окрема дія.
- `attributes`: те, що викликач передав у `createReservation()` або `updateReservation()`, разом із ключами, яких Lodgekit не знає. Для дії масив порожній. Форми панелі передають власні поля Lodgekit і поля [секції ціноутворення](#секція-ціноутворення).

Якщо ваш власний код виводить список бронювань із сумами, спершу викличте `Lodgekit::pricing()->load($reservations)`. Чому контракт, а не мапа моделей: [ADR-0015](https://github.com/mantr88/lodgekit/blob/main/docs/adr/0015-pricing-through-a-contract-not-the-model-map.md).

### Секція ціноутворення

Секцію ціноутворення у формі та перегляді бронювання теж можна замінити, не замінюючи ресурс. Прив'яжіть власну реалізацію `Lodgekit\Contracts\ReservationPricingSection` у сервіс-провайдері:

```php
use Lodgekit\Contracts\ReservationPricingSection;

$this->app->singleton(ReservationPricingSection::class, CustomPricingSection::class);
```

`form()` повертає секцію форми створення та редагування, `infolist()` — секцію сторінки перегляду. Щоб замінити лише одну з них, успадкуйте `Lodgekit\Filament\NightlyRatePricingSection` і перевизначте відповідний метод. Ті самі секції з'являються, коли ви відкриваєте `ReservationResource::form()` чи `ReservationResource::infolist()` у модальному вікні на власній сторінці; створення та редагування там усе одно мають іти через `createReservation()` і `updateReservation()`.

У модальному вікні обгорніть ці виклики в `ReservationResource::withFormErrors()` і передайте їй state path форми модального вікна. Тоді відмова з'явиться біля свого поля — і коли юніт щойно зайняли, і коли ваше ціноутворення викинуло `ValidationException` з ключем, що дорівнює назві одного з ваших полів. Без обгортки персонал не побачить жодного повідомлення.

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

У формі:

- Поля вашої секції потрапляють у `reservationSaved()` через `attributes`. Вони перевіряються, як будь-яке інше поле, тож поле з `required()` змушує співробітника щось вирішити перед збереженням.
- `Get` читає `room_type_id`, `unit_id`, `arrival_date`, `departure_date`, `adults` і `children`, а секція перемальовується, коли будь-яке з них змінюється.
- Форма заповнюється власними атрибутами бронювання. Поле з вашими даними заповнює себе саме, наприклад через `afterStateHydrated()`.
- Коли змінюється тип номера, форма записує в `nightly_rate` його базову ціну. Секція без такого поля створює нові бронювання за базовою ціною, а в наявних зберігає їхню ціну.

## Зайняття ночі без бронювання

Пакет, що розширює Lodgekit, може зайняти ніч юніта з власною метою, наприклад під ремонт. Зайнята ніч і бронювання не пускають одне одного, бо обидва є рядками `reservation_nights`, де пара «юніт і ніч» унікальна.

Lodgekit постачає `reservation_id` як not null, тому розширення робить колонку nullable власною міграцією. Ця міграція має виконуватися після опублікованих міграцій Lodgekit:

```php
Schema::table('reservation_nights', function (Blueprint $table): void {
    $table->unsignedBigInteger('reservation_id')->nullable()->change();
});
```

Далі воно вставляє по рядку на кожну ніч з `unit_id` та `night`. Порушення унікальності означає, що ніч уже зайнята:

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
    // Одна з ночей зайнята, тож не зайнято жодної
}
```

- Записуйте `night` рядком `Y-m-d` через `insert()`, за зростанням дат. `create()` на SQLite зберіг би ще й час, і такий рядок не зіткнувся б із ніччю бронювання.
- У зайняту ніч юніт не вільний, а відмова в бронюванні чи дії з ним називає ці ночі. Доки юніт має таку ніч, його не можна видалити. Завантаження враховує лише бронювання.
- Щоб звільнити ніч, видаліть свій рядок. Рядки з `reservation_id` належать Lodgekit.

## Мапа моделей

Кожну модель Lodgekit можна замінити класом, що її **розширює**, щоб додати поля, зв'язки чи поведінку. Мапа міститься в `config/lodgekit.php` (опублікуйте її через `lodgekit:install` або `--tag=lodgekit-config`):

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

- Можна вказати лише ті моделі, які ви замінюєте; решта зберігають значення за замовчуванням.
- Заміна, що не розширює модель, яку замінює, викидає `InvalidModelReplacement`, тож правила предметної області оригіналу продовжують діяти.
- Lodgekit визначає класи через мапу скрізь: у зв'язках, ресурсах Filament, сервісах, фабриках і демо-команді. Мапа міститься в конфігурації, а не в плагіні, тому що моделі використовуються й поза панеллю ([ADR-0002](docs/adr/0002-model-map-in-package-config.md)).
- Таблиці залишаються такими, якими їх створив Lodgekit. Додавайте власні колонки власною міграцією та зберігайте назву таблиці.
- Перевизначте `validationRules()` у заміні, щоб додати правила: `Lodgekit::createProperty()` і `updateProperty()` використовують правила заміни.
- Ресурси панелі показують лише власні поля Lodgekit. Вони не мають хука для додаткових полів форми, тому додане вами поле редагується через ваш власний ресурс (див. приклад нижче) або через код.

## Приклад: фото для типів номерів

У безкоштовному виданні фото немає; вони з'являться разом із віджетом бронювання в одному з наступних видань. До того часу ви можете додати їх до типів номерів самостійно, замінивши модель типу номера. Кроки: колонка, підклас, рядок у конфігурації та місце для редагування фото.

**1. Міграція для вашої власної колонки**

```php
Schema::table('room_types', function (Blueprint $table): void {
    $table->json('photos')->nullable();
});
```

**2. Модель, що розширює тип номера Lodgekit**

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

**3. Додайте її до мапи моделей** у `config/lodgekit.php`:

```php
'models' => [
    'room_type' => App\Models\RoomType::class,
],
```

Відтепер кожен зв'язок і кожен сервіс віддає ваш клас. Юніти повертають його з `$unit->roomType`, бронювання — з `$reservation->roomType`, а сервіс доступності повертає юніти, чий тип має фото:

```php
$unit = Lodgekit::availability()
    ->freeUnits($roomType, '2027-07-10', '2027-07-14', adults: 2)
    ->first();

$unit->roomType->photos;   // ['room-types/double-1.jpg', 'room-types/double-2.jpg']
```

`RoomType::factory()` також створює ваш клас, тож сидери й тести не потребують змін.

**4. Місце для редагування фото.** Типи номерів у панелі Lodgekit мають власну форму, тому створіть для фото невеликий власний ресурс над тією самою моделлю. Він визначає модель через мапу та використовує власний slug, тож не конфліктує з ресурсом Lodgekit:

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

    // Типова назва береться з назви моделі («Room Types») і стояла б поруч із власним пунктом Lodgekit
    protected static ?string $navigationLabel = 'Фото типів номерів';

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

Ресурс не має сторінки створення, тож персонал не може додавати тут типи номерів; їх, як і раніше, додають у власному ресурсі Lodgekit. Дві сторінки в `App\Filament\Resources\RoomTypePhotoResource\Pages` — звичайні сторінки Filament (`ListRecords` та `EditRecord` із `protected static string $resource = RoomTypePhotoResource::class;`). Зареєструйте ресурс у вашій панелі поруч із плагіном: `->resources([RoomTypePhotoResource::class])`. У прикладі для `FileUpload` явно вказано диск `public`, бо диск за замовчуванням залежить від `FILESYSTEM_DISK`, який у новому застосунку Laravel дорівнює `local` (приватний). Виконайте `php artisan storage:link`, щоб файли з диска `public` були доступні за посиланням. Також ресурс задає власний `$navigationLabel`: типова назва береться з назви моделі («Room Types») і стояла б у меню поруч із пунктом Lodgekit «Типи номерів»; задайте ще й `$modelLabel`, якщо хочете, щоб заголовки сторінок збігалися.

## Переклади

Кожен рядок інтерфейсу проходить через простір імен `lodgekit::` англійською та українською мовами. Мова визначається через `app()->getLocale()`.

Щоб змінити рядок, опублікуйте переклади та відредагуйте копію в `lang/vendor/lodgekit/`:

```bash
php artisan vendor:publish --tag=lodgekit-translations
```

Ключі згруповано за файлами: `property`, `room_type`, `unit`, `guest`, `reservation`, `daily_operations`, `dashboard` і `demo`. Редагуйте значення, а не ключі: код звертається до ключів за назвою. Щоб додати мову, скопіюйте `lang/vendor/lodgekit/en` до нової теки локалі та перекладіть. Щоб перейменувати лише розділи «Заїзди», «Проживають» або «Виїзди», скористайтеся [опціями плагіна](#опції-плагіна).

Повідомлення валідації самого Laravel, як-от «The guest field is required.», не входять до пакета, а новий застосунок Laravel має їх лише англійською. Для панелі іншою мовою встановіть файли цієї мови, наприклад через [laravel-lang/lang](https://github.com/Laravel-Lang/lang):

```bash
composer require --dev laravel-lang/lang
php artisan lang:add uk
```

## Демо-дані

```bash
php artisan lodgekit:demo [--force]
```

Наповнює інсталяцію закладом, типами номерів, юнітами, гостями та бронюваннями навколо сьогоднішнього дня (заїзди, проживаючі, виїзди, прострочені, скасовані) — для демо-панелі або скріншотів. Бронювання створюються через публічний PHP API, тож підпорядковуються захисту від овербукінгу й залишають справжню історію дій. Без `--force` команда відмовляється виконуватися, якщо бронювання вже існують.

## Тестування

```bash
composer test      # Pest
composer analyse   # PHPStan
composer test:lint # Pint
```

## Журнал змін

Див. [CHANGELOG](CHANGELOG.md).

## Участь у розробці

Див. [CONTRIBUTING](.github/CONTRIBUTING.md). Словник предметної області визначено в [GLOSSARY.md](GLOSSARY.md); архітектурні рішення зберігаються в [docs/adr](docs/adr).

## Вразливості безпеки

Див. [нашу політику безпеки](.github/SECURITY.md).

## Ліцензія

Ліцензія MIT (The MIT License). Див. [файл ліцензії](LICENSE.md).
