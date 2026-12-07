@extends('layouts.staff')

@section('title', 'Today')

{{-- Stat tiles follow the KPI-card pattern of "Admin Dashboard Cards" (wrapcoders) and "Dashboard Overview" (uniquesonu) on 21st.dev. --}}
@section('content')
    @php
        $hour = now()->hour;
        $greeting = $hour < 12 ? 'Good morning' : ($hour < 18 ? 'Good afternoon' : 'Good evening');
        $openJobs = $jobs->filter(fn ($job) => ! $job->status->isFinal())->count();
        $summary = $jobs->count().' '.Str::plural('job', $jobs->count()).' today'.($openJobs ? " · {$openJobs} still to do" : '');
        $tiles = [
            ['href' => route('admin.requests.index'), 'count' => $pendingCount, 'label' => 'New '.Str::plural('request', $pendingCount), 'icon' => 'inbox', 'chip' => 'bg-amber-100 text-amber-800', 'alert' => 'ring-amber-300 bg-amber-50'],
            ['href' => route('admin.schedule'), 'count' => $unassignedCount, 'label' => 'Need a technician', 'icon' => 'user', 'chip' => 'bg-rose-100 text-rose-800', 'alert' => 'ring-rose-300 bg-rose-50'],
            ['href' => route('admin.requests.index', ['tab' => 'waitlist']), 'count' => $waitlistCount, 'label' => 'Waiting list', 'icon' => 'hourglass', 'chip' => 'bg-orange-100 text-orange-800', 'alert' => ''],
        ];
    @endphp

    {{-- Greeting --}}
    <section class="relative overflow-hidden rounded-3xl bg-linear-to-br from-brand-700 via-brand-800 to-brand-900 p-5 text-white shadow-lift">
        <span class="pointer-events-none absolute -top-10 -right-10 h-40 w-40 rounded-full bg-cool-500/25 blur-2xl" aria-hidden="true"></span>
        <p class="relative font-semibold text-brand-100">{{ $today->format('l, F j') }}</p>
        <h1 class="relative text-2xl font-extrabold">{{ $greeting }}, {{ auth()->user()->firstName() }}</h1>
        <p class="relative mt-1 text-brand-100">{{ $summary }}</p>
        <a href="{{ route('admin.bookings.create') }}" class="btn btn-sm relative mt-4 bg-white text-brand-800 hover:bg-brand-50">
            <x-icon name="plus" class="h-5 w-5" /> New booking
        </a>
    </section>

    {{-- What needs attention --}}
    <div class="mt-4 grid grid-cols-3 gap-2.5">
        @foreach ($tiles as $tile)
            <a href="{{ $tile['href'] }}" @class(['card-link flex flex-col gap-2 p-3', $tile['alert'] => $tile['count'] > 0 && $tile['alert']])>
                <span class="icon-chip h-10 w-10 {{ $tile['chip'] }}"><x-icon :name="$tile['icon']" class="h-5 w-5" /></span>
                <span class="text-3xl leading-none font-extrabold">{{ $tile['count'] }}</span>
                <span class="text-sm leading-tight font-semibold text-slate-700">{{ $tile['label'] }}</span>
            </a>
        @endforeach
    </div>

    <section class="mt-6" aria-labelledby="agenda">
        <div class="mb-2 flex items-center justify-between">
            <h2 id="agenda" class="section-title mb-0">Today's jobs · {{ $jobs->count() }}</h2>
            <a href="{{ route('admin.schedule') }}" class="text-sm font-bold text-brand-700">Full schedule</a>
        </div>
        <div class="space-y-3">
            @forelse ($jobs as $job)
                @include('partials.job-card', ['job' => $job, 'href' => route('admin.bookings.show', $job)])
            @empty
                <div class="card py-8 text-center">
                    <span class="icon-chip mx-auto h-14 w-14 bg-slate-100 text-slate-500"><x-icon name="calendar" class="h-7 w-7" /></span>
                    <p class="mt-3 font-bold text-slate-800">No jobs today</p>
                    <p class="text-slate-600">New requests appear under Requests.</p>
                </div>
            @endforelse
        </div>
    </section>

    <section class="card mt-6 space-y-3" aria-labelledby="busy-today">
        <h2 id="busy-today" class="font-bold">How busy is today</h2>
        @foreach ($services as $service)
            <x-level-bar :info="$levels[$service->service_type_id][$today->format('Y-m-d')]" :service="$service" />
        @endforeach
    </section>
@endsection
