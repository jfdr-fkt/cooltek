@extends('layouts.staff')

@section('title', 'Schedule')

@use('App\Enums\BookingStatus')
@use('App\Enums\DayLevel')

@php
    $rank = ['open' => 0, 'busy' => 1, 'full' => 2, 'closed' => 3];
    $weekEnd = $weekStart->addDays(6);
@endphp

@section('content')
    <div class="flex items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">Schedule</h1>
        <a href="{{ route('admin.bookings.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus" class="h-5 w-5" /> New booking</a>
    </div>

    {{-- Week switcher --}}
    <div class="mt-4 flex items-center justify-between gap-2">
        <a class="icon-btn bg-white ring-1 ring-line" href="{{ route('admin.schedule', ['date' => $weekStart->subWeek()->format('Y-m-d')]) }}" aria-label="Previous week">
            <x-icon name="chevron-left" />
        </a>
        <p class="font-semibold">{{ $weekStart->format('M j') }} – {{ $weekEnd->format($weekStart->month === $weekEnd->month ? 'j' : 'M j') }}</p>
        <a class="icon-btn bg-white ring-1 ring-line" href="{{ route('admin.schedule', ['date' => $weekStart->addWeek()->format('Y-m-d')]) }}" aria-label="Next week">
            <x-icon name="chevron-right" />
        </a>
    </div>

    {{-- Week overview: the busiest level of any service on each day --}}
    <nav aria-label="Days of the week" class="mt-3 grid grid-cols-7 gap-1" data-current-group>
        @for ($i = 0; $i < 7; $i++)
            @php
                $d = $weekStart->addDays($i);
                $key = $d->format('Y-m-d');
                $worst = collect($week)->map(fn ($days) => $days[$key]['level'])->sortByDesc(fn ($l) => $rank[$l->value])->first() ?? DayLevel::Open;
                $isCurrent = $d->isSameDay($day);
            @endphp
            <a href="{{ route('admin.schedule', ['date' => $key]) }}" class="day relative min-h-20 px-0"
               data-level="{{ $worst->value }}"
               @if ($isCurrent) aria-current="date" @endif>
                <span class="text-xs font-medium">{{ $d->format('D') }}@if ($d->isToday())<span class="sr-only"> (today)</span>@endif</span>
                <span class="text-xl leading-tight font-semibold">{{ $d->format('j') }}</span>
                <span class="day-level text-[0.7rem] before:hidden">{{ $worst->shortLabel() }}</span>
                @if ($d->isToday())
                    <span class="absolute top-1.5 right-1.5 h-1.5 w-1.5 rounded-full bg-cool-500" aria-hidden="true"></span>
                @endif
            </a>
        @endfor
    </nav>

    <form method="GET" action="{{ route('admin.schedule') }}" class="mt-3 flex items-center gap-2">
        <label for="date" class="sr-only">Go to a date</label>
        <input type="date" id="date" name="date" class="input min-h-11 flex-1 py-1" value="{{ $day->format('Y-m-d') }}">
        <button class="btn btn-secondary btn-sm" type="submit">Go</button>
        @unless ($day->isToday())
            <a class="btn btn-soft btn-sm" href="{{ route('admin.schedule') }}">Today</a>
        @endunless
    </form>

    <section class="mt-6" aria-labelledby="jobs-heading">
        <h2 id="jobs-heading" class="section-title">{{ $day->isToday() ? 'Today' : $day->format('l, M j') }} · {{ $jobs->count() }} {{ Str::plural('job', $jobs->count()) }}</h2>
        <div class="stagger space-y-3">
            @forelse ($jobs as $job)
                <div>
                    @include('partials.job-card', ['job' => $job, 'href' => route('admin.bookings.show', $job)])
                    @if ($job->technicians->isEmpty() && in_array($job->status, [BookingStatus::Confirmed, BookingStatus::Scheduled, BookingStatus::Delayed], true))
                        <form method="POST" action="{{ route('admin.bookings.assign', $job) }}" class="-mt-2 flex gap-2 rounded-b-2xl bg-rose-50 px-3 pt-4 pb-3 ring-1 ring-rose-200">
                            @csrf
                            <label for="tech-{{ $job->booking_id }}" class="sr-only">Technician for {{ $job->customer->full_name }}</label>
                            <select id="tech-{{ $job->booking_id }}" name="technician_id" class="input min-h-11 py-1" required>
                                <option value="">Pick a technician…</option>
                                @foreach ($staff as $person)
                                    <option value="{{ $person->user_id }}">{{ $person->full_name }}</option>
                                @endforeach
                            </select>
                            <button type="submit" class="btn btn-primary btn-sm shrink-0">Assign</button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="card py-8 text-center">
                    <x-icon name="calendar" class="mx-auto h-10 w-10 text-slate-400" />
                    <p class="mt-2 font-semibold text-slate-700">No jobs on this day</p>
                </div>
            @endforelse
        </div>
    </section>

    <section class="card mt-6 space-y-3" aria-labelledby="busy-heading">
        <div class="flex items-center justify-between gap-2">
            <h2 id="busy-heading" class="font-semibold">How busy</h2>
            <a class="btn btn-soft btn-sm" href="{{ route('admin.settings', ['date' => $day->format('Y-m-d')]) }}#mark-day">Mark this day</a>
        </div>
        @foreach ($services as $service)
            <x-level-bar :info="$dayLevels[$service->service_type_id][$day->format('Y-m-d')]" :service="$service" />
        @endforeach
    </section>
@endsection
