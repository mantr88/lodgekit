{{-- Filament's styles sit in @layer components, so these unlayered rules win without !important. --}}
<style>
    @media (pointer: coarse) {
        .fi-modal-close-btn,
        .fi-no-notification-close-btn {
            width: 2.75rem;
            height: 2.75rem;
        }

        .fi-modal-close-btn .fi-icon,
        .fi-no-notification-close-btn .fi-icon {
            width: 1.75rem;
            height: 1.75rem;
        }

        {{-- The wider negative margin takes up the extra size, so that the notification does not grow. --}}
        .fi-no-notification-close-btn {
            margin: -0.75rem;
        }

        {{-- Filament reserves 1.5rem beside a heading, less than the larger button covers, most of all in a slide-over. The selectors are the ones Filament reserves it on. --}}
        .fi-modal-window-has-close-btn:not(.fi-modal-window-has-icon) :is(.fi-modal-eyebrow, .fi-modal-heading),
        .fi-modal-window-has-close-btn:is(.fi-align-start, .fi-align-left) :is(.fi-modal-eyebrow, .fi-modal-heading) {
            margin-inline-end: 2.75rem;
        }

        {{-- A centered heading needs the same on both sides to stay centered. --}}
        .fi-modal-window-has-close-btn.fi-align-center:not(.fi-modal-window-has-icon) :is(.fi-modal-eyebrow, .fi-modal-heading) {
            margin-inline-start: 2.75rem;
        }
    }
</style>
