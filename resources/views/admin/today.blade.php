@extends('layouts.staff')

@section('title', 'Today')
@section('wide', true)

{{-- Stat tiles follow the KPI-card pattern of "Admin Dashboard Cards" (wrapcoders) and "Dashboard Overview" (uniquesonu) on 21st.dev. --}}
@section('content')
    @php
        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
        $openJobs = $jobs->filter(fn ($job) => ! $job->status->isFinal())->count();
        $summary = $jobs->count().' '.Str::plural('job', $jobs->count()).' today'.($openJobs ? " · {$openJobs} still to do" : '');
        $tiles = [
            ['href' => route('admin.requests.index'), 'count' => $pendingCount, 'label' => 'New '.Str::plural('request', $pendingCount), 'alert' => 'border-amber-300 bg-amber-50', 'dot' => 'bg-amber-500'],
            ['href' => route('admin.schedule'), 'count' => $unassignedCount, 'label' => 'Need a technician', 'alert' => 'border-rose-300 bg-rose-50', 'dot' => 'bg-rose-500'],
            ['href' => route('admin.requests.index', ['tab' => 'waitlist']), 'count' => $waitlistCount, 'label' => 'Waiting list', 'alert' => '', 'dot' => 'bg-slate-400'],
        ];
    @endphp

    {{-- Greeting --}}
    <div class="flex flex-wrap items-end justify-between gap-x-4 gap-y-3">
        <div>
            <p class="text-slate-600">{{ $today->format('l, F j') }}</p>
            <h1 class="text-[1.75rem] leading-tight font-semibold">{{ $greeting }}, {{ auth()->user()->firstName() }}</h1>
            <p class="mt-0.5 text-slate-600">{{ $summary }}</p>
        </div>
        <a href="{{ route('admin.bookings.create') }}" class="btn btn-primary btn-sm">
            <x-icon name="plus" class="h-5 w-5" /> New booking
        </a>
    </div>

    {{-- Computers: today on the left, the wider view (busy level, this month, calls) on the right. --}}
    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_21rem] lg:items-start lg:gap-6">
    <div class="min-w-0">
    {{-- Job alarms nobody has answered yet: the most urgent thing on the page. --}}
    @foreach ($ringing as $job)
        @php($reminder = $job->reminders->where('user_id', auth()->id())->sortByDesc('remind_at')->first() ?? $job->reminders->sortByDesc('remind_at')->first())
        <a href="{{ route('alarms.show', $reminder) }}" class="mt-4 flex items-center gap-3 rounded-2xl bg-amber-50 p-3 ring-1 ring-amber-300 transition-colors hover:bg-amber-100">
            <span class="alarm-bell is-ringing h-10 w-10" aria-hidden="true"><x-icon name="bell" class="h-5 w-5" /></span>
            <span class="min-w-0 flex-1">
                <span class="block font-semibold text-amber-950">No answer yet: {{ $job->timeLabel() }} job</span>
                <span class="block text-sm text-amber-900">{{ $job->customer->full_name }} · {{ $job->area->area_name }}. Tap to answer.</span>
            </span>
            <x-icon name="chevron-right" class="shrink-0 text-amber-700" />
        </a>
    @endforeach

    {{-- What needs attention --}}
    <div class="stagger mt-5 grid grid-cols-3 gap-2 min-[360px]:gap-2.5">
        @foreach ($tiles as $tile)
            @php($needsAttention = $tile['count'] > 0 && $tile['alert'])
            <a href="{{ $tile['href'] }}" @class(['card-link flex flex-col p-2.5 min-[360px]:p-3', $tile['alert'] => $needsAttention])>
                <span class="flex items-center gap-1.5 text-[1.75rem] leading-none font-semibold">
                    {{ $tile['count'] }}
                    @if ($needsAttention)
                        <span class="h-2 w-2 rounded-full {{ $tile['dot'] }}" aria-hidden="true"></span>
                    @endif
                </span>
                <span class="mt-2 text-[0.8125rem] leading-snug hyphens-auto text-slate-700 min-[360px]:text-sm">{{ $tile['label'] }}</span>
            </a>
        @endforeach
    </div>

    <section class="mt-7" aria-labelledby="agenda">
        <div class="mb-2 flex items-center justify-between gap-3">
            <h2 id="agenda" class="section-title mb-0">Today's jobs · {{ $jobs->count() }}</h2>
            <a href="{{ route('admin.schedule') }}" class="text-[0.9375rem] font-medium text-brand-700">Full schedule</a>
        </div>
        <div class="stagger space-y-2.5">
            @forelse ($jobs as $job)
                @include('partials.job-card', ['job' => $job, 'href' => route('admin.bookings.show', $job), 'alarm' => $alarmStates[$job->booking_id]])
            @empty
                <div class="card py-8 text-center">
                    <p class="font-medium">No jobs today</p>
                    <p class="text-slate-600">New requests appear under Requests.</p>
                </div>
            @endforelse
        </div>
    </section>

    </div>

    <aside class="mt-7 space-y-4 lg:sticky lg:top-20 lg:mt-5" aria-label="At a glance">
        <section class="card space-y-3" aria-labelledby="busy-today">
            <h2 id="busy-today" class="font-semibold">How busy is today</h2>
            @foreach ($services as $service)
                <x-level-bar :info="$levels[$service->service_type_id][$today->format('Y-m-d')]" :service="$service" />
            @endforeach
        </section>

        <a href="{{ route('admin.reports') }}" class="card-link block" aria-labelledby="month-heading">
            <span class="flex items-center justify-between gap-3">
                <span id="month-heading" class="font-semibold">{{ $today->format('F') }} so far</span>
                <x-icon name="chart" class="h-5 w-5 text-brand-700" />
            </span>
            <span class="mt-3 grid grid-cols-2 gap-3">
                <span>
                    <span class="block text-2xl leading-none font-semibold tabular-nums">{{ $month['jobs'] }}</span>
                    <span class="mt-1 block text-sm text-slate-600">jobs done</span>
                </span>
                <span>
                    <span class="block text-2xl leading-none font-semibold tabular-nums">₱{{ number_format($month['earnings'], 0) }}</span>
                    <span class="mt-1 block text-sm text-slate-600">earned</span>
                </span>
            </span>
            <span class="mt-3 inline-flex items-center gap-1 text-sm font-medium text-brand-700">Open reports <x-icon name="arrow-right" class="h-4 w-4" /></span>
        </a>

        <a href="{{ route('admin.followups.index') }}" @class(['card-link flex items-center gap-3', 'border-amber-300 bg-amber-50' => $callsToMake > 0])>
            <span class="list-icon"><x-icon name="phone" /></span>
            <span class="min-w-0 flex-1">
                <span class="block font-semibold">{{ $callsToMake }} {{ Str::plural('customer', $callsToMake) }} to call</span>
                <span class="block text-sm text-slate-600">Cleanings due, warranties ending, waiting list</span>
            </span>
            <x-icon name="chevron-right" class="shrink-0 text-slate-400" />
        </a>
    </aside>
    </div>
@endsection
