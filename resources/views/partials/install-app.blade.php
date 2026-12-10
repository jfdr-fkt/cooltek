{{--
    Install as an app (app.js, initInstallPrompt): appears when the browser offers it (Android Chrome,
    computers) or with the Share steps on an iPhone, and stays hidden once Cooltek runs installed.
--}}
<div class="card flex items-center gap-3 {{ $class ?? '' }}" data-install hidden>
    <img src="{{ asset('app-icons/icon-192.png') }}" alt="" width="48" height="48" class="h-12 w-12 shrink-0 rounded-xl">
    <div class="min-w-0 flex-1">
        <p class="font-semibold">Install the Cooltek Staff app</p>
        <p class="text-sm text-slate-600">Opens full screen, like any app.</p>
        <p class="mt-1 text-sm font-medium" data-install-ios hidden>On iPhone: tap Share, then <span class="font-semibold">Add to Home Screen</span>.</p>
    </div>
    <button type="button" class="btn btn-primary btn-sm shrink-0" data-install-button hidden><x-icon name="download" class="h-5 w-5" /> Install</button>
</div>
