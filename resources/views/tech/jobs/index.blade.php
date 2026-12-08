@extends('layouts.staff')

@section('title', 'My jobs')

@section('content')
    <p class="font-semibold text-slate-600">{{ $today->format('l, F j') }}</p>
    <h1 class="text-2xl font-semibold">My jobs today</h1>

    @if ($overdue->isNotEmpty())
        <section class="mt-4" aria-labelledby="overdue-heading">
            <h2 id="overdue-heading" class="section-title text-rose-800">Not finished yet</h2>
            <div class="stagger space-y-3">
                @foreach ($overdue as $job)
                    @include('partials.job-card', ['job' => $job, 'href' => route('tech.jobs.show', $job), 'showTeam' => false, 'showDate' => true])
                @endforeach
            </div>
        </section>
    @endif

    <section class="mt-4" aria-labelledby="today-heading">
        <h2 id="today-heading" class="section-title">Today · {{ $todayJobs->count() }}</h2>
        <div class="stagger space-y-3">
            @forelse ($todayJobs as $job)
                @include('partials.job-card', ['job' => $job, 'href' => route('tech.jobs.show', $job), 'showTeam' => false])
            @empty
                <div class="card py-8 text-center">
                    <x-icon name="check" class="mx-auto h-10 w-10 text-emerald-600" />
                    <p class="mt-2 font-semibold text-slate-700">No jobs for you today</p>
                </div>
            @endforelse
        </div>
    </section>

    @if ($upcoming->isNotEmpty())
        <section class="mt-6" aria-labelledby="upcoming-heading">
            <h2 id="upcoming-heading" class="section-title">Coming up</h2>
            <div class="stagger space-y-3">
                @foreach ($upcoming as $job)
                    @include('partials.job-card', ['job' => $job, 'href' => route('tech.jobs.show', $job), 'showTeam' => false, 'showDate' => true])
                @endforeach
            </div>
        </section>
    @endif
@endsection
