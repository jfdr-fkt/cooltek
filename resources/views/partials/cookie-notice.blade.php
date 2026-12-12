{{--
    Cookie notice. Cooltek only sets strictly necessary cookies (session and CSRF security),
    so there is nothing to accept or reject and no pre-ticked boxes. The notice informs and
    links to the full policy. Dismissing it is remembered in localStorage, not in a cookie.
--}}
<div id="cookie-notice" hidden role="region" aria-label="{{ __('Cookie notice') }}"
     class="rise fixed inset-x-3 bottom-[calc(0.75rem+env(safe-area-inset-bottom))] z-40 mx-auto max-w-xl rounded-2xl border border-line bg-white py-2 pr-2 pl-4 shadow-float">
    <div class="flex items-center gap-3">
        <p class="flex-1 text-sm text-slate-700">
            {{ __('Only cookies the site needs. No tracking.') }}
            <a class="link" href="{{ route('legal.cookies') }}">{{ __('Details') }}</a>
        </p>
        <button type="button" data-dismiss class="btn btn-soft btn-sm shrink-0">OK</button>
    </div>
</div>
