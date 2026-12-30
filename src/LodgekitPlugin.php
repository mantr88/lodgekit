<?php

namespace Lodgekit;

use Closure;
use Filament\Contracts\Plugin;
use Filament\Panel;
use Filament\Resources\ResourceConfiguration;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\Widget;
use Lodgekit\Enums\DailyOperationsView;
use Lodgekit\Filament\Pages\PropertySettings;
use Lodgekit\Filament\Resources\DailyOperationsResource;
use Lodgekit\Filament\Resources\GuestResource;
use Lodgekit\Filament\Resources\ReservationResource;
use Lodgekit\Filament\Resources\RoomTypeResource;
use Lodgekit\Filament\Resources\UnitResource;
use Lodgekit\Filament\Widgets\TodayStatsWidget;
use UnitEnum;

class LodgekitPlugin implements Plugin
{
    protected string | UnitEnum | null $navigationGroup = null;

    protected bool $dashboardWidgets = true;

    protected bool $touchFriendly = false;

    protected bool $fullScreenButton = false;

    /**
     * @var array<string, bool>
     */
    protected array $dailyOperationsViews = [];

    /**
     * @var array<string, string | Closure>
     */
    protected array $dailyOperationsLabels = [];

    public function getId(): string
    {
        return 'lodgekit';
    }

    public function register(Panel $panel): void
    {
        $panel
            ->pages([
                PropertySettings::class,
            ])
            ->resources([
                RoomTypeResource::class,
                UnitResource::class,
                GuestResource::class,
                ReservationResource::class,
                ...$this->dailyOperationsConfigurations(),
            ])
            ->widgets($this->dashboardWidgetClasses())
            ->renderHook(PanelsRenderHook::STYLES_AFTER, $this->renderTouchFriendlyStyles(...))
            // Asked when the page is rendered: ->spa() may be called after ->plugin()
            ->renderHook(PanelsRenderHook::GLOBAL_SEARCH_AFTER, fn (): string => $this->renderFullScreenButton($panel));
    }

    public function boot(Panel $panel): void {}

    public function navigationGroup(string | UnitEnum | null $group): static
    {
        $this->navigationGroup = $group;

        return $this;
    }

    public function getNavigationGroup(): string | UnitEnum | null
    {
        return $this->navigationGroup;
    }

    /**
     * Shows or hides the Arrivals view (it is shown by default).
     */
    public function arrivals(bool $enabled = true): static
    {
        return $this->dailyOperationsView(DailyOperationsView::Arrivals, $enabled);
    }

    /**
     * Shows or hides the In-house view (it is shown by default).
     */
    public function inHouse(bool $enabled = true): static
    {
        return $this->dailyOperationsView(DailyOperationsView::InHouse, $enabled);
    }

    /**
     * Shows or hides the Departures view (it is shown by default).
     */
    public function departures(bool $enabled = true): static
    {
        return $this->dailyOperationsView(DailyOperationsView::Departures, $enabled);
    }

    /**
     * Relabels the Arrivals view; null restores the translated default.
     */
    public function arrivalsLabel(string | Closure | null $label): static
    {
        return $this->dailyOperationsLabel(DailyOperationsView::Arrivals, $label);
    }

    /**
     * Relabels the In-house view; null restores the translated default.
     */
    public function inHouseLabel(string | Closure | null $label): static
    {
        return $this->dailyOperationsLabel(DailyOperationsView::InHouse, $label);
    }

    /**
     * Relabels the Departures view; null restores the translated default.
     */
    public function departuresLabel(string | Closure | null $label): static
    {
        return $this->dailyOperationsLabel(DailyOperationsView::Departures, $label);
    }

    /**
     * Shows or hides the dashboard widgets (they are shown by default).
     */
    public function dashboardWidgets(bool $enabled = true): static
    {
        $this->dashboardWidgets = $enabled;

        return $this;
    }

    public function isDashboardWidgetsEnabled(): bool
    {
        return $this->dashboardWidgets;
    }

    /**
     * Enlarges the close buttons of dialogs and notifications on touch screens, on every page of
     * the panel, the application's own too (off by default).
     */
    public function touchFriendly(bool $condition = true): static
    {
        $this->touchFriendly = $condition;

        return $this;
    }

    public function isTouchFriendly(): bool
    {
        return $this->touchFriendly;
    }

    /**
     * Adds a full screen button to the top bar, on every page of the panel (off by default). It is
     * shown only when the panel uses SPA mode: a browser leaves full screen on a full page load.
     */
    public function fullScreenButton(bool $condition = true): static
    {
        $this->fullScreenButton = $condition;

        return $this;
    }

    public function hasFullScreenButton(): bool
    {
        return $this->fullScreenButton;
    }

    public function isDailyOperationsViewEnabled(DailyOperationsView $view): bool
    {
        return $this->dailyOperationsViews[$view->value] ?? true;
    }

    /**
     * The label of a view in the navigation and as its page title: the one set here, or the translated default.
     */
    public function getDailyOperationsLabel(DailyOperationsView $view): string
    {
        $label = $this->dailyOperationsLabels[$view->value] ?? null;

        if ($label instanceof Closure) {
            $label = $label();
        }

        return filled($label)
            ? (string) $label
            : (string) __('lodgekit::daily_operations.views.' . $view->translationKey());
    }

    public static function make(): static
    {
        return app(static::class);
    }

    public static function get(): static
    {
        /** @var static $plugin */
        $plugin = filament(app(static::class)->getId());

        return $plugin;
    }

    protected function dailyOperationsView(DailyOperationsView $view, bool $enabled): static
    {
        $this->dailyOperationsViews[$view->value] = $enabled;

        return $this;
    }

    protected function dailyOperationsLabel(DailyOperationsView $view, string | Closure | null $label): static
    {
        if ($label === null) {
            unset($this->dailyOperationsLabels[$view->value]);
        } else {
            $this->dailyOperationsLabels[$view->value] = $label;
        }

        return $this;
    }

    protected function renderTouchFriendlyStyles(): string
    {
        if (! $this->isTouchFriendly()) {
            return '';
        }

        // PHPStan does not know the package's views: its service provider does not boot during analysis
        /** @var view-string $view */
        $view = 'lodgekit::touch-friendly';

        return view($view)->render();
    }

    protected function renderFullScreenButton(Panel $panel): string
    {
        // Without SPA mode every navigation is a full page load, which would drop full screen
        if (! $this->hasFullScreenButton() || ! $panel->hasSpaMode()) {
            return '';
        }

        /** @var view-string $view */
        $view = 'lodgekit::full-screen-button';

        return view($view)->render();
    }

    /**
     * @return list<class-string<Widget>>
     */
    protected function dashboardWidgetClasses(): array
    {
        return $this->dashboardWidgets ? [TodayStatsWidget::class] : [];
    }

    /**
     * @return list<ResourceConfiguration>
     */
    protected function dailyOperationsConfigurations(): array
    {
        $configurations = [];

        foreach (DailyOperationsView::cases() as $view) {
            if ($this->isDailyOperationsViewEnabled($view)) {
                $configurations[] = DailyOperationsResource::make($view->value);
            }
        }

        return $configurations;
    }
}
