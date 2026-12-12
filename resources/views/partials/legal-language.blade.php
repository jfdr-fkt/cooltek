{{-- On the English-only legal pages: tells a Bisaya or Filipino reader why, in their language. --}}
@if (app()->getLocale() !== 'en')
    <p class="card text-sm text-slate-700" lang="{{ app()->getLocale() }}">
        {{ __('This page is in English because it is the official policy. Questions? Call the shop and we will explain it in your language.') }}
    </p>
@endif
