@extends('layouts.staff')

@section('title', 'Job alarms')

@section('content')
    <x-back :href="route('menu')" label="More" />
    <h1 class="text-2xl font-semibold">Job alarms on this phone</h1>
    <p class="mt-1 text-slate-600">
        Before each job, this phone rings {{ $lead }} minutes ahead, then every {{ $repeat }} minutes until someone answers:
        <strong class="font-semibold text-ink">On it</strong>, <strong class="font-semibold text-ink">Delay</strong> or <strong class="font-semibold text-ink">Send a technician</strong>.
    </p>

    @unless ($ready)
        <div class="mt-4 flex items-start gap-3 rounded-2xl bg-amber-50 p-4 text-amber-950 ring-1 ring-amber-200">
            <x-icon name="info" class="shrink-0 text-amber-700" />
            <p>Phone alarms are not set up on this server yet (the VAPID keys are missing). Alarms still show on the Today page.</p>
        </div>
    @else
        {{-- app.js (initPushControls) turns this on: asks the browser, then saves this phone. --}}
        <section class="card mt-4" data-push data-key="{{ $publicKey }}" data-save="{{ route('alarms.subscribe') }}" data-has-phone="{{ $hasPhone ? '1' : '0' }}" aria-labelledby="push-heading">
            <div class="flex items-center gap-3">
                <span @class(['alarm-bell', 'is-on' => $hasPhone]) aria-hidden="true"><x-icon name="bell" class="h-6 w-6" /></span>
                <div>
                    <h2 id="push-heading" class="font-semibold">{{ $hasPhone ? 'On for your phone' : 'Off' }}</h2>
                    <p class="text-sm text-slate-600" data-push-status aria-live="polite">{{ $hasPhone ? 'Alarms go to the phone you turned them on with.' : 'Turn them on with the phone you carry to jobs.' }}</p>
                </div>
            </div>
            <button type="button" class="btn btn-primary btn-lg js-only mt-4 w-full" data-push-on>
                <x-icon name="bell" /> {{ $hasPhone ? 'Use this phone for alarms' : 'Turn on alarms on this phone' }}
            </button>
            <noscript><p class="mt-3 text-sm text-slate-600">Turning alarms on needs JavaScript.</p></noscript>
        </section>

        @if ($hasPhone)
            <div class="mt-3 grid gap-2 sm:grid-cols-2">
                <form method="POST" action="{{ route('alarms.test') }}">
                    @csrf
                    <button type="submit" class="btn btn-secondary w-full"><x-icon name="bell" /> Send a test alarm</button>
                </form>
                <form method="POST" action="{{ route('alarms.unsubscribe') }}" data-confirm="Turn off job alarms for your phone?">
                    @csrf
                    <button type="submit" class="btn btn-secondary w-full text-rose-800"><x-icon name="x" /> Turn off</button>
                </form>
            </div>
        @endif

        <h2 class="section-title mt-6">On an iPhone</h2>
        <ol class="card list-decimal space-y-1 pl-9 text-slate-700">
            <li>Open this page in Safari.</li>
            <li>Tap Share, then <strong class="font-semibold text-ink">Add to Home Screen</strong>.</li>
            <li>Open Cooltek Staff from the Home Screen and turn alarms on here.</li>
        </ol>
        <p class="mt-3 text-sm text-slate-600">Android: Chrome works as is. The alarm shows even when the browser is closed.</p>
    @endunless
@endsection
