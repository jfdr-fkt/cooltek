@extends('layouts.staff')

@section('title', __('Booking requests'))

@use('App\Enums\DayLevel')

@section('content')
    <div class="flex items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">{{ __('Requests') }}</h1>
        <a href="{{ route('admin.bookings.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus" class="h-5 w-5" /> {{ __('New booking') }}</a>
    </div>

    <nav aria-label="{{ __('Request lists') }}" class="seg mt-4" data-current-group="slide">
        <a href="{{ route('admin.requests.index') }}" class="seg-item" @if ($tab === 'pending') aria-current="page" @endif>
            {{ __('New') }} <span class="badge bg-amber-100 text-amber-900">{{ $pendingCount }}</span>
        </a>
        <a href="{{ route('admin.requests.index', ['tab' => 'waitlist']) }}" class="seg-item" @if ($tab === 'waitlist') aria-current="page" @endif>
            {{ __('Waiting list') }} <span class="badge bg-orange-100 text-orange-900">{{ $waitlistCount }}</span>
        </a>
    </nav>

    <div class="stagger mt-4 space-y-2.5">
        @forelse ($requests as $request)
            @php($level = $levels[$request->booking_id] ?? null)
            <a href="{{ route('admin.bookings.show', $request) }}" class="card-link flex items-start gap-3">
                <span class="min-w-0 flex-1">
                    <span class="flex items-baseline justify-between gap-3">
                        <span class="min-w-0 text-[1.0625rem] leading-snug font-semibold">{{ $request->customer->full_name }}</span>
                        <span class="shrink-0 text-sm text-slate-500">{{ $request->created_at->diffForHumans(short: true) }}</span>
                    </span>
                    <span class="mt-0.5 block text-slate-600">{{ $request->servicesLabel() }} · {{ $request->area->area_name }}</span>
                    <span class="mt-2 flex flex-wrap items-center gap-1.5">
                        <span class="badge bg-slate-100 text-slate-800"><x-icon name="calendar" class="h-4 w-4" /> {{ $request->preferred_date->translatedFormat('D, M j') }}</span>
                        @if ($level?->needsOverride())
                            <span @class(['badge border', 'border-rose-200 bg-rose-50 text-rose-900' => $level === DayLevel::Full, 'border-slate-300 bg-slate-100 text-slate-800' => $level === DayLevel::Closed])>{{ $level->label() }}</span>
                        @endif
                        @if ($request->source->value !== 'link')
                            <span class="badge bg-slate-100 text-slate-700">{{ $request->source->label() }}</span>
                        @endif
                    </span>
                </span>
                <x-icon name="chevron-right" class="mt-1 shrink-0 text-slate-400" />
            </a>
        @empty
            <div class="card py-10 text-center">
                <x-icon name="check" class="mx-auto h-9 w-9 text-emerald-600" />
                <p class="mt-2 font-medium text-slate-700">{{ $tab === 'waitlist' ? __('Nobody is waiting.') : __('All caught up!') }}</p>
            </div>
        @endforelse
    </div>

    <div class="mt-4">{{ $requests->links() }}</div>
@endsection
