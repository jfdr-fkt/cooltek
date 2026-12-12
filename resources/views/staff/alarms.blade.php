@extends('layouts.staff')

@section('title', __('Job alarms'))

@section('content')
    <x-back :href="route('menu')" :label="__('More')" class="lg:hidden" />
    <h1 class="text-2xl font-semibold">{{ __('Job alarms on this phone') }}</h1>
    <p class="mt-1 text-slate-600">{{ __('Rings :lead minutes before each job, then every :repeat minutes until someone answers.', ['lead' => $lead, 'repeat' => $repeat]) }}</p>

    @if ($inApp && ! $ready)
        <div class="mt-4 flex items-start gap-3 rounded-2xl bg-amber-50 p-4 text-amber-950 ring-1 ring-amber-200">
            <x-icon name="info" class="shrink-0 text-amber-700" />
            <p>{{ __('App alarms are not set up on this server yet (the Firebase key is missing). Alarms still show on the Today page.') }}</p>
        </div>
    @elseif ($inApp)
        {{-- The Cooltek Staff app rings by itself; app.js (initAppAlarmSettings) ticks off what the phone allows. --}}
        <section class="card mt-4" data-app-alarms aria-labelledby="app-alarms-heading">
            <h2 id="app-alarms-heading" class="font-semibold">{{ __('Rings like an alarm clock') }}</h2>
            <ul class="mt-2 divide-y divide-line">
                @foreach ([
                    'token' => __('Connected to Cooltek'),
                    'notifications' => __('Notifications allowed'),
                    'fullScreen' => __('Shows over the lock screen'),
                    'background' => __('Works with the screen off'),
                ] as $check => $label)
                    <li class="flex min-h-13 items-center gap-3 py-2" data-app-check="{{ $check }}">
                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-emerald-50 text-emerald-700" data-app-ok hidden><x-icon name="check" class="h-5 w-5" /></span>
                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-amber-50 text-amber-700" data-app-wait><x-icon name="{{ $check === 'token' ? 'hourglass' : 'alert' }}" class="h-5 w-5" /></span>
                        <span class="min-w-0 flex-1">{{ $label }}</span>
                        @unless ($check === 'token')
                            <button type="button" class="btn btn-secondary btn-sm shrink-0" data-app-open="{{ $check }}" hidden>{{ __('Allow') }}</button>
                        @endunless
                    </li>
                @endforeach
                {{-- Phones such as Tecno, Infinix, itel and vivo keep apps they did not start from waking up,
                     and do not say whether Cooltek is allowed: the person opens the screen and says so. --}}
                <li class="py-2" data-app-check="autostart" hidden>
                    <div class="flex min-h-13 items-center gap-3">
                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-emerald-50 text-emerald-700" data-app-ok hidden><x-icon name="check" class="h-5 w-5" /></span>
                        <span class="grid h-8 w-8 shrink-0 place-items-center rounded-full bg-amber-50 text-amber-700" data-app-wait><x-icon name="alert" class="h-5 w-5" /></span>
                        <span class="min-w-0 flex-1">{{ __('Allowed to start by itself (Auto-start)') }}</span>
                        <button type="button" class="btn btn-secondary btn-sm shrink-0" data-app-open="autostart" hidden>{{ __('Open') }}</button>
                    </div>
                    <div class="mt-1 pl-11" data-app-autostart-help hidden>
                        <p class="text-sm text-slate-600">{{ __('Find') }} <strong>Cooltek Staff</strong> {{ __('in the list and turn it on. Then come back here.') }}</p>
                        <button type="button" class="btn btn-secondary btn-sm mt-2" data-app-confirm="autostart"><x-icon name="check" class="h-5 w-5" /> {{ __('It\'s on') }}</button>
                    </div>
                </li>
            </ul>
            <p class="mt-2 text-sm text-slate-600" data-app-backups hidden></p>
        </section>

        <div class="mt-3 flex items-start gap-3 rounded-2xl bg-emerald-50 p-4 text-emerald-950 ring-1 ring-emerald-200" data-app-all-set hidden>
            <x-icon name="check" class="shrink-0 text-emerald-700" />
            <p><span class="font-semibold">{{ __('All set.') }}</span> {{ __('Send a test alarm, then turn the screen off: it should ring within a minute.') }}</p>
        </div>

        <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
            <form method="POST" action="{{ route('alarms.test') }}">
                @csrf
                <button type="submit" class="btn btn-primary w-full"><x-icon name="bell" /> {{ __('Send a test alarm') }}</button>
            </form>
            {{-- The phone's sound picker; app.js shows the chosen sound's name. --}}
            <button type="button" class="btn btn-secondary w-full" data-app-open="sound"><x-icon name="sliders" /> <span class="min-w-0 truncate">{{ __('Alarm sound') }}<span class="font-normal" data-app-sound hidden></span></span></button>
        </div>
    @elseif (! $ready)
        <div class="mt-4 flex items-start gap-3 rounded-2xl bg-amber-50 p-4 text-amber-950 ring-1 ring-amber-200">
            <x-icon name="info" class="shrink-0 text-amber-700" />
            <p>{{ __('Phone alarms are not set up on this server yet (the VAPID keys are missing). Alarms still show on the Today page.') }}</p>
        </div>
    @else
        {{-- app.js (initPushControls) turns this on: asks the browser, then saves this phone. --}}
        <section class="card mt-4" data-push data-key="{{ $publicKey }}" data-save="{{ route('alarms.subscribe') }}" data-has-phone="{{ $hasPhone ? '1' : '0' }}" aria-labelledby="push-heading">
            <div class="flex items-center gap-3">
                <span @class(['alarm-bell', 'is-on' => $hasPhone]) aria-hidden="true"><x-icon name="bell" class="h-6 w-6" /></span>
                <div>
                    <h2 id="push-heading" class="font-semibold">{{ $hasPhone ? __('On for your phone') : __('Off') }}</h2>
                    <p class="text-sm text-slate-600" data-push-status aria-live="polite">{{ $hasPhone ? __('Alarms go to the phone you turned them on with.') : __('Turn them on with the phone you carry to jobs.') }}</p>
                </div>
            </div>
            <button type="button" class="btn btn-primary btn-lg js-only mt-4 w-full" data-push-on>
                <x-icon name="bell" /> {{ $hasPhone ? __('Use this phone for alarms') : __('Turn on alarms on this phone') }}
            </button>
            <noscript><p class="mt-3 text-sm text-slate-600">{{ __('Turning alarms on needs JavaScript.') }}</p></noscript>
        </section>

        @if ($hasPhone)
            <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
                <form method="POST" action="{{ route('alarms.test') }}">
                    @csrf
                    <button type="submit" class="btn btn-secondary w-full"><x-icon name="bell" /> {{ __('Send a test alarm') }}</button>
                </form>
                <form method="POST" action="{{ route('alarms.unsubscribe') }}" data-hold="{{ __('Turn off job alarms for your phone?') }}">
                    @csrf
                    <button type="submit" class="btn btn-secondary w-full text-rose-800"><x-icon name="x" /> {{ __('Turn off') }}</button>
                </form>
            </div>
        @endif

        {{-- iPhones only get alarms from the installed app; the card says how. --}}
        @include('partials.install-app', ['class' => 'mt-4'])

        <h2 class="section-title mt-6">{{ __('Make it hard to miss') }}</h2>
        <div class="card space-y-3">
            <p>{{ __('With Cooltek open on screen, an alarm also sounds a loud siren until you answer.') }}</p>
            <button type="button" class="btn btn-secondary js-only w-full" data-siren-test><x-icon name="bell" /> {{ __('Play the alarm sound') }}</button>
            <p class="text-sm text-slate-600">{{ __('On Android, give the alarms their own loud ringtone: press and hold a Cooltek notification, then Settings, then Sound.') }}</p>
        </div>
    @endif
@endsection
