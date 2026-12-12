@extends('layouts.staff')

@section('title', __('Schedule'))

@use('App\Enums\BookingStatus')
@use('App\Enums\DayLevel')

@php
    $weekEnd = $weekStart->addDays(6);
@endphp

@section('content')
    <div class="flex items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">{{ __('Schedule') }}</h1>
        <a href="{{ route('admin.bookings.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus" class="h-5 w-5" /> {{ __('New booking') }}</a>
    </div>

    {{-- Week switcher --}}
    <div class="mt-4 flex items-center justify-between gap-2">
        <a class="icon-btn bg-white ring-1 ring-line" href="{{ route('admin.schedule', ['date' => $weekStart->subWeek()->format('Y-m-d')]) }}" aria-label="{{ __('Previous week') }}">
            <x-icon name="chevron-left" />
        </a>
        <p class="font-semibold">{{ $weekStart->translatedFormat('M j') }} – {{ $weekEnd->format($weekStart->month === $weekEnd->month ? 'j' : 'M j') }}</p>
        <a class="icon-btn bg-white ring-1 ring-line" href="{{ route('admin.schedule', ['date' => $weekStart->addWeek()->format('Y-m-d')]) }}" aria-label="{{ __('Next week') }}">
            <x-icon name="chevron-right" />
        </a>
    </div>

    {{-- Week overview: a day is marked Full or Closed when any service is --}}
    <nav aria-label="{{ __('Days of the week') }}" class="mt-3 grid grid-cols-7 gap-1" data-current-group>
        @for ($i = 0; $i < 7; $i++)
            @php
                $d = $weekStart->addDays($i);
                $key = $d->format('Y-m-d');
                $worst = DayLevel::worst(...collect($week)->map(fn (array $days): DayLevel => $days[$key]['level'])->values()->all());
                $isCurrent = $d->isSameDay($day);
            @endphp
            <a href="{{ route('admin.schedule', ['date' => $key]) }}" class="day relative min-h-20 px-0"
               data-level="{{ $worst->value }}"
               @if ($isCurrent) aria-current="date" @endif>
                <span class="text-xs font-medium">{{ $d->translatedFormat('D') }}@if ($d->isToday())<span class="sr-only"> {{ __('(today)') }}</span>@endif</span>
                <span class="text-xl leading-tight font-semibold">{{ $d->format('j') }}</span>
                <span class="day-level text-[0.7rem] before:hidden">{{ $worst->shortLabel() }}</span>
                @if ($d->isToday())
                    <span class="absolute top-1.5 right-1.5 h-1.5 w-1.5 rounded-full bg-cool-500" aria-hidden="true"></span>
                @endif
            </a>
        @endfor
    </nav>

    <form method="GET" action="{{ route('admin.schedule') }}" class="mt-3 flex items-center gap-2">
        <label for="date" class="sr-only">{{ __('Go to a date') }}</label>
        <input type="date" id="date" name="date" class="input min-h-11 flex-1 py-1" value="{{ $day->format('Y-m-d') }}">
        <button class="btn btn-secondary btn-sm" type="submit">{{ __('Go') }}</button>
        @unless ($day->isToday())
            <a class="btn btn-soft btn-sm" href="{{ route('admin.schedule') }}">{{ __('Today') }}</a>
        @endunless
    </form>

    <section class="mt-6" aria-labelledby="jobs-heading">
        <div class="mb-3 flex items-center justify-between gap-3">
            <h2 id="jobs-heading" class="section-title mb-0">{{ $day->isToday() ? __('Today') : $day->translatedFormat('l, M j') }} · {{ trans_choice(':count job|:count jobs', $jobs->count()) }}</h2>
            <a class="btn btn-soft btn-sm shrink-0" href="{{ route('admin.settings', ['date' => $day->format('Y-m-d')]) }}#mark-day">{{ __('Mark this day') }}</a>
        </div>
        <div class="stagger space-y-3">
            @forelse ($jobs as $job)
                <div>
                    @include('partials.job-card', ['job' => $job, 'href' => route('admin.bookings.show', $job)])
                    @if ($job->technicians->isEmpty() && in_array($job->status, [BookingStatus::Confirmed, BookingStatus::Scheduled, BookingStatus::Delayed], true))
                        <form method="POST" action="{{ route('admin.bookings.assign', $job) }}" class="-mt-2 rounded-b-2xl bg-rose-50 px-3 pt-4 pb-3 ring-1 ring-rose-200">
                            @csrf
                            <fieldset>
                                <legend class="mb-2 text-sm font-medium text-rose-950">{{ __('Who goes to :name? Tick one or more.', ['name' => $job->customer->full_name]) }}</legend>
                                <x-crew-picker :staff="$staff" prefix="crew-{{ $job->booking_id }}" />
                            </fieldset>
                            <button type="submit" class="btn btn-primary btn-sm mt-3 w-full">{{ __('Assign') }}</button>
                        </form>
                    @endif
                </div>
            @empty
                <div class="card py-8 text-center">
                    <x-icon name="calendar" class="mx-auto h-10 w-10 text-slate-400" />
                    <p class="mt-2 font-semibold text-slate-700">{{ __('No jobs on this day') }}</p>
                </div>
            @endforelse
        </div>
    </section>

@endsection
