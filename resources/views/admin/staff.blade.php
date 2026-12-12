@extends('layouts.staff')

@section('title', 'Staff accounts')

@section('content')
    <x-back :href="route('menu')" label="More" class="lg:hidden" />
    <h1 class="text-2xl font-semibold">Staff accounts</h1>

    @if (session('temporary_password'))
        @php
            $temp = session('temporary_password');
        @endphp
        <div role="alert" class="mt-4 rounded-xl border-2 border-amber-600 bg-amber-50 p-4 text-amber-950">
            <p class="font-semibold">Temporary password for {{ $temp['name'] }}</p>
            <p class="mt-2 font-mono text-2xl tracking-wider">{{ $temp['password'] }}</p>
            <p class="mt-2 font-semibold">Shown only once. Give it to them in person.</p>
        </div>
    @endif

    <div class="mt-4">
        <x-error-summary />
    </div>

    <ul class="stagger mt-2 space-y-3">
        @foreach ($staff as $person)
            <li class="card">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <p class="font-semibold">{{ $person->full_name }}</p>
                        <p class="text-sm text-slate-700">{{ $person->role->label() }} · {{ \App\Support\PhoneNumber::format($person->contact_number) }}</p>
                        @if ($person->must_change_password)
                            <span class="badge mt-1 bg-amber-100 text-amber-900">Temporary password</span>
                        @endif
                    </div>
                    <span class="badge {{ $person->isActive() ? 'bg-emerald-100 text-emerald-900' : 'bg-slate-200 text-slate-800' }}">{{ $person->status->label() }}</span>
                </div>
                @if ($person->isActive())
                    @php
                        $alarmPhone = \App\Support\StaffApp::alarmPhone($person);
                        [$alarmTone, $alarmText] = match ($alarmPhone['state']) {
                            'ready' => ['bg-emerald-50 text-emerald-900', 'Job alarms ready on the Cooltek Staff app'],
                            'setup' => ['bg-amber-50 text-amber-950', 'Job alarms need setting up on their phone: '.implode(', ', $alarmPhone['missing'])],
                            'connected' => ['bg-amber-50 text-amber-950', 'Has the Cooltek Staff app, but it needs updating to check its alarms'],
                            'browser' => ['bg-slate-100 text-slate-800', 'Job alarms in the browser only (they can be missed when the screen is off)'],
                            default => ['bg-slate-100 text-slate-800', 'Job alarms not set up'],
                        };
                    @endphp
                    <p class="mt-3 rounded-lg px-3 py-2 text-sm {{ $alarmTone }}" data-alarm-phone="{{ $alarmPhone['state'] }}">
                        {{ $alarmText }}
                        @if ($alarmPhone['checkedAt'])
                            <span class="block text-xs opacity-80">Last checked {{ $alarmPhone['checkedAt']->diffForHumans() }}</span>
                        @endif
                    </p>
                @endif
                @unless ($person->is(auth()->user()))
                    <div class="mt-3 flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('admin.staff.reset', $person) }}" data-hold="Reset the password of {{ $person->full_name }}? They will be logged out.">
                            @csrf
                            <button type="submit" class="btn btn-secondary btn-sm">Reset password</button>
                        </form>
                        <form method="POST" action="{{ route('admin.staff.toggle', $person) }}" data-hold="{{ $person->isActive() ? 'Deactivate' : 'Activate' }} {{ $person->full_name }}?">
                            @csrf
                            <button type="submit" class="btn btn-sm {{ $person->isActive() ? 'btn-danger' : 'btn-secondary' }}">{{ $person->isActive() ? 'Deactivate' : 'Activate' }}</button>
                        </form>
                    </div>
                @else
                    <span class="badge mt-2 bg-brand-50 text-brand-800">You</span>
                @endunless
            </li>
        @endforeach
    </ul>

    <section aria-labelledby="add-staff" class="mt-6">
        <h2 id="add-staff" class="mb-2 text-lg font-semibold">Add staff</h2>
        <form method="POST" action="{{ route('admin.staff.store') }}" class="card space-y-4">
            @csrf
            <div>
                <label for="full_name" class="label">Full name</label>
                <input type="text" id="full_name" name="full_name" class="input" maxlength="100" value="{{ old('full_name') }}" required>
                <x-field-error name="full_name" />
            </div>
            <div>
                <label for="contact_number" class="label">Mobile number (used to log in)</label>
                <input type="tel" id="contact_number" name="contact_number" class="input" inputmode="tel" maxlength="16" value="{{ old('contact_number') }}" required>
                <x-field-error name="contact_number" />
            </div>
            <fieldset>
                <legend class="label">Role</legend>
                <div class="grid grid-cols-2 gap-2">
                    @foreach (\App\Enums\UserRole::cases() as $role)
                        <div>
                            <input type="radio" class="peer sr-only" id="role-{{ $role->value }}" name="role" value="{{ $role->value }}" @checked(old('role', 'technician') === $role->value) required>
                            <label for="role-{{ $role->value }}" class="choice">{{ $role->label() }}</label>
                        </div>
                    @endforeach
                </div>
            </fieldset>
            <button type="submit" class="btn btn-primary w-full">Create account</button>
        </form>
    </section>
@endsection
