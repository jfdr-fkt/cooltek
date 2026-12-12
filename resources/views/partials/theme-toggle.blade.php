{{-- Light/dark switch (app.js; js-only: hidden when JavaScript is off). The choice is kept in this browser only. --}}
<button type="button" class="icon-btn js-only shrink-0" data-theme-toggle aria-pressed="false">
    <span class="sr-only">{{ __('Dark mode') }}</span>
    <x-icon name="moon" class="dark:hidden" />
    <x-icon name="sun" class="hidden dark:block" />
</button>
