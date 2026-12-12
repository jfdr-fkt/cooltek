@use('App\Support\StaffApp')
{{--
    Getting the staff app. Android phones download the Cooltek Staff app (it rings job alarms like an
    alarm clock) once it is published (STAFF_APP_URL). Otherwise the browser's own install (app.js,
    initInstallPrompt): it appears when the browser offers it, or with the Share steps on an iPhone.
    Nothing is shown inside the app itself.
--}}
@unless (StaffApp::inApp())
    @if (StaffApp::onAndroid() && StaffApp::downloadUrl())
        <div class="card flex items-center gap-3 {{ $class ?? '' }}">
            <img src="{{ asset('app-icons/icon-192.png') }}" alt="" width="48" height="48" class="h-12 w-12 shrink-0 rounded-xl">
            <div class="min-w-0 flex-1">
                <p class="font-semibold">{{ __('Get the Cooltek Staff app') }}</p>
                <p class="text-sm text-slate-600">{{ __('Job alarms ring like an alarm clock.') }}</p>
            </div>
            <a href="{{ StaffApp::downloadUrl() }}" class="btn btn-primary btn-sm shrink-0" rel="noopener"><x-icon name="download" class="h-5 w-5" /> {{ __('Get it') }}</a>
        </div>
    @else
        <div class="card flex items-center gap-3 {{ $class ?? '' }}" data-install hidden>
            <img src="{{ asset('app-icons/icon-192.png') }}" alt="" width="48" height="48" class="h-12 w-12 shrink-0 rounded-xl">
            <div class="min-w-0 flex-1">
                <p class="font-semibold">{{ __('Install the Cooltek Staff app') }}</p>
                <p class="text-sm text-slate-600">{{ __('Opens full screen, like any app.') }}</p>
                <p class="mt-1 text-sm font-medium" data-install-ios hidden>{{ __('On iPhone: tap Share, then') }} <span class="font-semibold">{{ __('Add to Home Screen') }}</span>.</p>
            </div>
            <button type="button" class="btn btn-primary btn-sm shrink-0" data-install-button hidden><x-icon name="download" class="h-5 w-5" /> {{ __('Install') }}</button>
        </div>
    @endif
@endunless
