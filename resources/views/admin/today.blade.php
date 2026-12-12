@extends('layouts.staff')

@section('title', __('Today'))

{{-- Stat tiles follow the KPI-card pattern of "Admin Dashboard Cards" (wrapcoders) and "Dashboard Overview" (uniquesonu) on 21st.dev. --}}
@section('content')
    @php
        $hour = now()->hour;
        $greeting = $hour < 12 ? __('Good morning') : ($hour < 18 ? __('Good afternoon') : __('Good evening'));
        $openJobs = $jobs->filter(fn ($job) => ! $job->status->isFinal())->count();
        $summary = trans_choice(':count job today|:count jobs today', $jobs->count()).($openJobs ? ' · '.__(':count still to do', ['count' => $openJobs]) : '');
        // Most urgent first, one colour per tier: red do first, amber today, blue this week, grey to know.
        // A tile is coloured only while it has something in it.
        $tiles = [
            ['href' => route('admin.schedule'), 'count' => $unassignedCount, 'label' => __('Need a technician'), 'icon' => 'users', 'tier' => 'urgent'],
            ['href' => route('admin.requests.index'), 'count' => $pendingCount, 'label' => trans_choice('New request|New requests', $pendingCount), 'icon' => 'inbox', 'tier' => 'today'],
            ['href' => route('admin.followups.index'), 'count' => $callsToMake, 'label' => __('To call'), 'icon' => 'phone', 'tier' => 'week'],
            ['href' => route('admin.requests.index', ['tab' => 'waitlist']), 'count' => $waitlistCount, 'label' => __('Waiting list'), 'icon' => 'hourglass', 'tier' => 'info'],
        ];
        $tierClasses = [
            'urgent' => ['tile' => 'border-rose-300 bg-rose-50', 'icon' => 'bg-rose-100 text-rose-700'],
            'today' => ['tile' => 'border-amber-300 bg-amber-50', 'icon' => 'bg-amber-100 text-amber-800'],
            'week' => ['tile' => 'border-brand-200 bg-brand-50', 'icon' => 'bg-brand-100 text-brand-700'],
            'info' => ['tile' => '', 'icon' => 'bg-slate-100 text-slate-600'],
        ];
    @endphp

    <div class="flex flex-wrap items-end justify-between gap-x-4 gap-y-3">
        <div>
            <p class="text-slate-600">{{ $today->translatedFormat('l, F j') }}</p>
            <h1 class="text-[1.75rem] leading-tight font-semibold">{{ $greeting }}, {{ auth()->user()->firstName() }}</h1>
            <p class="mt-0.5 text-slate-600">{{ $summary }}</p>
        </div>
        <a href="{{ route('admin.bookings.create') }}" class="btn btn-primary btn-sm">
            <x-icon name="plus" class="h-5 w-5" /> {{ __('New booking') }}
        </a>
    </div>

    {{-- Job alarms nobody has answered yet: the most urgent thing on the page. --}}
    @foreach ($ringing as $job)
        @php($reminder = $job->reminders->where('user_id', auth()->id())->sortByDesc('remind_at')->first() ?? $job->reminders->sortByDesc('remind_at')->first())
        <a href="{{ route('alarms.show', $reminder) }}" class="mt-4 flex items-center gap-3 rounded-2xl bg-amber-50 p-3 ring-1 ring-amber-300 transition-colors hover:bg-amber-100">
            <span class="alarm-bell is-ringing h-10 w-10" aria-hidden="true"><x-icon name="bell" class="h-5 w-5" /></span>
            <span class="min-w-0 flex-1">
                <span class="block font-semibold text-amber-950">{{ __('No answer yet: :time job', ['time' => $job->timeLabel()]) }}</span>
                <span class="block text-sm text-amber-900">{{ $job->customer->full_name }} · {{ $job->area->area_name }}</span>
            </span>
            <x-icon name="chevron-right" class="shrink-0 text-amber-700" />
        </a>
    @endforeach

    {{-- What needs attention --}}
    <div class="stagger mt-5 grid grid-cols-2 gap-2.5 sm:grid-cols-4">
        @foreach ($tiles as $tile)
            @php($colours = $tile['count'] > 0 ? $tierClasses[$tile['tier']] : ['tile' => '', 'icon' => 'bg-slate-100 text-slate-500'])
            <a href="{{ $tile['href'] }}" @class(['card-link flex flex-col p-3', $colours['tile']])>
                <span class="flex items-start justify-between gap-2">
                    <span class="text-[1.75rem] leading-none font-semibold">{{ $tile['count'] }}</span>
                    <span class="grid h-8 w-8 place-items-center rounded-lg {{ $colours['icon'] }}"><x-icon :name="$tile['icon']" class="h-5 w-5" /></span>
                </span>
                <span class="mt-2 text-sm leading-snug text-slate-700">{{ $tile['label'] }}</span>
            </a>
        @endforeach
    </div>

    <section class="mt-7" aria-labelledby="agenda">
        <div class="mb-2 flex items-center justify-between gap-3">
            <h2 id="agenda" class="section-title mb-0">{{ __('Today\'s jobs · :count', ['count' => $jobs->count()]) }}</h2>
            <a href="{{ route('admin.schedule') }}" class="text-[0.9375rem] font-medium text-brand-700">{{ __('Full schedule') }}</a>
        </div>
        <div class="stagger space-y-2.5">
            @forelse ($jobs as $job)
                @include('partials.job-card', ['job' => $job, 'href' => route('admin.bookings.show', $job), 'alarm' => $alarmStates[$job->booking_id]])
            @empty
                <div class="card py-8 text-center">
                    <p class="font-medium">{{ __('No jobs today') }}</p>
                </div>
            @endforelse
        </div>
    </section>
@endsection
