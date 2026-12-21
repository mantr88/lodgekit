<?php

use Filament\Facades\Filament;
use Illuminate\Support\Facades\Gate;
use Lodgekit\Filament\Pages\PropertySettings;
use Lodgekit\Lodgekit;
use Lodgekit\LodgekitPlugin;
use Lodgekit\Models\Property;
use Lodgekit\Tests\Support\CustomProperty;
use Lodgekit\Tests\Support\DenyUpdatePolicy;
use Lodgekit\Tests\Support\GuardedPage;
use Lodgekit\Tests\Support\TestUser;

use function Pest\Livewire\livewire;

beforeEach(function () {
    Filament::setCurrentPanel('admin');

    $this->actingAs(TestUser::make());
});

function existingProperty(): Property
{
    return Lodgekit::createProperty([
        'name' => 'Villa Rosa',
        'timezone' => 'Europe/Kyiv',
        'currency' => 'UAH',
        'check_in_hour' => 14,
        'check_out_hour' => 12,
    ]);
}

it('registers the plugin in the panel', function () {
    expect(Filament::getPlugin('lodgekit'))->toBeInstanceOf(LodgekitPlugin::class)
        ->and(Filament::getCurrentPanel()->getPages())->toContain(PropertySettings::class);
});

it('renders the settings page', function () {
    $this->get(PropertySettings::getUrl())->assertSuccessful();
});

it('shows a create form with no time zone and no currency preselected on first visit', function () {
    // app.timezone is usually UTC, which is almost never the property's own: staff must choose one
    config()->set('app.timezone', 'UTC');

    livewire(PropertySettings::class)
        ->assertFormSet([
            'timezone' => null,
            'currency' => null,
        ]);
});

it('explains what the time zone controls', function () {
    livewire(PropertySettings::class)
        ->assertSee(__('lodgekit::property.helpers.timezone'));
});

it('creates the property from the first-visit form', function () {
    livewire(PropertySettings::class)
        ->fillForm([
            'name' => 'Villa Rosa',
            'address' => '12 Lime Street, Lviv',
            'timezone' => 'Europe/Kyiv',
            'currency' => 'UAH',
            'check_in_hour' => 15,
            'check_out_hour' => 11,
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Lodgekit::property())
        ->name->toBe('Villa Rosa')
        ->currency->toBe('UAH')
        ->check_in_hour->toBe(15);
});

it('requires the time zone and the currency to be submitted', function (string $field) {
    livewire(PropertySettings::class)
        ->fillForm([
            'name' => 'Villa Rosa',
            'timezone' => 'Europe/Kyiv',
            'currency' => 'UAH',
            $field => null,
        ])
        ->call('save')
        ->assertHasFormErrors([$field => 'required']);

    expect(Lodgekit::hasProperty())->toBeFalse();
})->with(['timezone', 'currency']);

it('validates the time zone and the currency', function (string $field, string $value) {
    livewire(PropertySettings::class)
        ->fillForm([
            'name' => 'Villa Rosa',
            'timezone' => 'Europe/Kyiv',
            'currency' => 'UAH',
            $field => $value,
        ])
        ->call('save')
        ->assertHasFormErrors([$field]);

    expect(Lodgekit::hasProperty())->toBeFalse();
})->with([
    ['timezone', 'Mars/Olympus'],
    ['currency', 'XXQ'],
]);

it('fills the form from the existing property', function () {
    existingProperty();

    livewire(PropertySettings::class)
        ->assertFormSet([
            'name' => 'Villa Rosa',
            'timezone' => 'Europe/Kyiv',
            'currency' => 'UAH',
        ]);
});

it('persists an edit', function () {
    existingProperty();

    livewire(PropertySettings::class)
        ->fillForm(['name' => 'Villa Blanca', 'timezone' => 'Europe/Warsaw', 'currency' => 'EUR'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Lodgekit::property())
        ->name->toBe('Villa Blanca')
        ->timezone->toBe('Europe/Warsaw')
        ->currency->toBe('EUR');
});

it('keeps a single property when saved repeatedly', function () {
    livewire(PropertySettings::class)
        ->fillForm(['name' => 'Villa Rosa', 'timezone' => 'Europe/Kyiv', 'currency' => 'UAH'])
        ->call('save')
        ->fillForm(['name' => 'Villa Blanca'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Property::query()->count())->toBe(1)
        ->and(Lodgekit::property()->name)->toBe('Villa Blanca');
});

it('edits the replacement model when one is configured', function () {
    config()->set('lodgekit.models.property', CustomProperty::class);

    livewire(PropertySettings::class)
        ->fillForm(['name' => 'Villa Rosa', 'timezone' => 'Europe/Kyiv', 'currency' => 'UAH'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(Lodgekit::property())->toBeInstanceOf(CustomProperty::class);
});

it('redirects other Lodgekit pages to the settings page until the property exists', function () {
    $this->get(GuardedPage::getUrl())->assertRedirect(PropertySettings::getUrl());
});

it('lets other Lodgekit pages open once the property exists', function () {
    existingProperty();

    $this->get(GuardedPage::getUrl())->assertSuccessful();
});

it('lets every panel user open the settings page while the host has no policy for the property', function () {
    expect(PropertySettings::canAccess())->toBeTrue();
});

it('leaves access to the settings page to the host policy for the property', function () {
    Gate::policy(Property::class, DenyUpdatePolicy::class);

    expect(PropertySettings::canAccess())->toBeFalse();

    existingProperty();

    expect(PropertySettings::canAccess())->toBeFalse();
});

it('puts the settings page in the navigation group given to the plugin', function () {
    expect(PropertySettings::getNavigationGroup())->toBe('Stays');
});

it('translates the page title in English and Ukrainian', function () {
    expect(PropertySettings::getNavigationLabel())->toBe(__('lodgekit::property.navigation_label', locale: 'en'));

    app()->setLocale('uk');

    expect(PropertySettings::getNavigationLabel())
        ->toBe(__('lodgekit::property.navigation_label', locale: 'uk'))
        ->not->toBe(__('lodgekit::property.navigation_label', locale: 'en'));
});
