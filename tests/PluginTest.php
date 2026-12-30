<?php

use Filament\Facades\Filament;
use Illuminate\Support\Arr;
use Lodgekit\Filament\Pages\PropertySettings;
use Lodgekit\LodgekitPlugin;
use Lodgekit\Tests\Support\TestUser;

it('offers a fluent touch friendly option, off by default', function () {
    $plugin = LodgekitPlugin::make();

    expect($plugin->isTouchFriendly())->toBeFalse()
        ->and($plugin->touchFriendly())->toBe($plugin)
        ->and($plugin->isTouchFriendly())->toBeTrue()
        ->and($plugin->touchFriendly(false)->isTouchFriendly())->toBeFalse();
});

it('enlarges the close buttons on touch screens only when asked to', function (bool $touchFriendly) {
    Filament::setCurrentPanel('admin');
    Filament::getPanel('admin')->getPlugin('lodgekit')->touchFriendly($touchFriendly);
    $this->actingAs(TestUser::create(['name' => 'John Staff', 'email' => 'john@example.test', 'password' => 'secret']));

    $response = $this->get(PropertySettings::getUrl())->assertSuccessful();

    $touchFriendly
        ? $response->assertSee('@media (pointer: coarse)', false)
            ->assertSee('.fi-modal-close-btn', false)
            ->assertSee('.fi-no-notification-close-btn', false)
            ->assertSee('.fi-modal-heading', false)
        : $response->assertDontSee('@media (pointer: coarse)', false);
})->with([
    'on' => true,
    'off' => false,
]);

it('offers a fluent full screen button option, off by default', function () {
    $plugin = LodgekitPlugin::make();

    expect($plugin->hasFullScreenButton())->toBeFalse()
        ->and($plugin->fullScreenButton())->toBe($plugin)
        ->and($plugin->hasFullScreenButton())->toBeTrue()
        ->and($plugin->fullScreenButton(false)->hasFullScreenButton())->toBeFalse();
});

it('prints the full screen button only with the option and SPA mode', function (bool $option, bool $spa) {
    Filament::setCurrentPanel('admin');
    Filament::getPanel('admin')->getPlugin('lodgekit')->fullScreenButton($option);
    // After the plugin was registered, as a panel provider may call spa() after plugin()
    Filament::getPanel('admin')->spa($spa);
    $this->actingAs(TestUser::create(['name' => 'John Staff', 'email' => 'john@example.test', 'password' => 'secret']));

    $response = $this->get(PropertySettings::getUrl())->assertSuccessful();

    $option && $spa
        ? $response->assertSee('document.documentElement.requestFullscreen()', false)
            ->assertSee('document.exitFullscreen()', false)
            ->assertSee('aria-label="Full screen"', false)
            ->assertSee('aria-label="Exit full screen"', false)
        : $response->assertDontSee('requestFullscreen', false)
            ->assertDontSee('exitFullscreen', false);
})->with([
    'on' => true,
    'off' => false,
])->with([
    'SPA mode' => true,
    'full page loads' => false,
]);

it('labels the full screen button in the language of the app', function () {
    app()->setLocale('uk');
    Filament::setCurrentPanel('admin');
    Filament::getPanel('admin')->getPlugin('lodgekit')->fullScreenButton();
    Filament::getPanel('admin')->spa();
    $this->actingAs(TestUser::create(['name' => 'John Staff', 'email' => 'john@example.test', 'password' => 'secret']));

    $this->get(PropertySettings::getUrl())
        ->assertSuccessful()
        ->assertSee('aria-label="На весь екран"', false)
        ->assertSee('aria-label="Вийти з повноекранного режиму"', false);
});

it('offers a fluent navigation group option', function () {
    $plugin = LodgekitPlugin::make();

    expect($plugin->getNavigationGroup())->toBeNull()
        ->and($plugin->navigationGroup('Stays'))->toBe($plugin)
        ->and($plugin->getNavigationGroup())->toBe('Stays');
});

it('ships the same translation keys in English and Ukrainian', function (string $file) {
    $en = require __DIR__ . "/../resources/lang/en/{$file}";
    $uk = require __DIR__ . "/../resources/lang/uk/{$file}";

    expect(array_keys(Arr::dot($uk)))->toEqualCanonicalizing(array_keys(Arr::dot($en)));
})->with([
    'property.php',
    'room_type.php',
    'unit.php',
    'guest.php',
    'reservation.php',
    'daily_operations.php',
    'demo.php',
    'lodgekit.php',
]);
