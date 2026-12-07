{{-- Light/dark switch. It needs JavaScript (app.js shows it); the choice is kept in this browser only. --}}
<button type="button" class="icon-btn shrink-0" data-theme-toggle aria-pressed="false" hidden>
    <span class="sr-only">Dark mode</span>
    <x-icon name="moon" class="dark:hidden" />
    <x-icon name="sun" class="hidden dark:block" />
</button>
