{{--
    Cookie notice. Cooltek only sets strictly necessary cookies (session and CSRF security),
    so there is nothing to accept or reject and no pre-ticked boxes. The notice informs and
    links to the full policy. Dismissing it is remembered in localStorage, not in a cookie.
--}}
<div id="cookie-notice" hidden role="region" aria-label="Cookie notice"
     class="fixed inset-x-3 bottom-3 z-40 mx-auto max-w-xl rounded-2xl bg-slate-900 p-4 text-white shadow-xl">
    <div class="flex items-center gap-3">
        <p class="flex-1">
            Only cookies needed for the site to work. No tracking.
            <a class="font-semibold underline" href="{{ route('legal.cookies') }}">Details</a>
        </p>
        <button type="button" data-dismiss class="btn btn-sm shrink-0 bg-white text-slate-900">OK</button>
    </div>
</div>
