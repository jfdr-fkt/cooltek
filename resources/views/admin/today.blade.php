@extends('layouts.staff')

@section('title', 'Today')

@section('content')
    <div class="flex items-end justify-between gap-3">
        <div>
            <p class="font-semibold text-slate-600">{{ $today->format('l, F j') }}</p>
            <h1 class="text-2xl font-extrabold">Hi, {{ auth()->user()->firstName() }}</h1>
        </div>
        <a href="{{ route('admin.bookings.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus" class="h-5 w-5" /> New booking</a>
    </div>

    {{-- What needs attention, biggest first --}}
    <div class="mt-4 grid grid-cols-3 gap-2">
        <a href="{{ route('admin.requests.index') }}"
           @class(['card-link text-center', 'bg-amber-50 ring-amber-300' => $pendingCount > 0])>
            <span class="block text-3xl font-extrabold">{{ $pendingCount }}</span>
            <span class="font-semibold text-slate-700">New {{ Str::plural('request', $pendingCount) }}</span>
        </a>
        <a href="{{ route('admin.schedule') }}"
           @class(['card-link text-center', 'bg-rose-50 ring-rose-300' => $unassignedCount > 0])>
            <span class="block text-3xl font-extrabold">{{ $unassignedCount }}</span>
            <span class="font-semibold text-slate-700">Need a technician</span>
        </a>
        <a href="{{ route('admin.requests.index', ['tab' => 'waitlist']) }}" class="card-link text-center">
            <span class="block text-3xl font-extrabold">{{ $waitlistCount }}</span>
            <span class="font-semibold text-slate-700">Waiting list</span>
        </a>
    </div>

    <section class="mt-6" aria-labelledby="agenda">
        <h2 id="agenda" class="section-title">Today's jobs · {{ $jobs->count() }}</h2>
        <div class="space-y-3">
            @forelse ($jobs as $job)
                @include('partials.job-card', ['job' => $job, 'href' => route('admin.bookings.show', $job)])
            @empty
                <div class="card py-8 text-center">
                    <x-icon name="calendar" class="mx-auto h-10 w-10 text-slate-400" />
                    <p class="mt-2 font-semibold text-slate-700">No jobs today</p>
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
