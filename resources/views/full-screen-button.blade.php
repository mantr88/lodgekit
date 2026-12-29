{{-- The top bar is kept by x-persist in SPA mode, so this state outlives the page and follows the document, not clicks: Escape and system gestures leave full screen too. --}}
<div
    x-data="{ isFullScreen: !! document.fullscreenElement }"
    x-on:fullscreenchange.document="isFullScreen = !! document.fullscreenElement"
    x-show="document.fullscreenEnabled"
    x-cloak
>
    {{-- The whole document, not a part of the page, so that dialogs and notifications stay visible. --}}
    <x-filament::icon-button
        color="gray"
        icon="heroicon-o-arrows-pointing-out"
        :label="__('lodgekit::lodgekit.full_screen.enter')"
        x-show="! isFullScreen"
        x-on:click="document.documentElement.requestFullscreen().catch(() => {})"
    />

    <x-filament::icon-button
        color="gray"
        icon="heroicon-o-arrows-pointing-in"
        :label="__('lodgekit::lodgekit.full_screen.exit')"
        x-cloak
        x-show="isFullScreen"
        x-on:click="document.exitFullscreen().catch(() => {})"
    />
</div>
