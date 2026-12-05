@extends('layouts.staff')

@section('title', 'Booking requests')

@section('content')
    <div class="flex items-center justify-between gap-3">
        <h1 class="text-2xl font-extrabold">Requests</h1>
        <a href="{{ route('admin.bookings.create') }}" class="btn btn-primary btn-sm"><x-icon name="plus" class="h-5 w-5" /> New booking</a>
    </div>

    <nav aria-label="Request lists" class="seg mt-4">
        <a href="{{ route('admin.requests.index') }}" class="seg-item" @if ($tab === 'pending') aria-current="page" @endif>
            New <span class="badge bg-amber-100 text-amber-900">{{ $pendingCount }}</span>
        </a>
        <a href="{{ route('admin.requests.index', ['tab' => 'waitlist']) }}" class="seg-item" @if ($tab === 'waitlist') aria-current="page" @endif>
            Waiting list <span class="badge bg-orange-100 text-orange-900">{{ $waitlistCount }}</span>
        </a>
    </nav>

    <div class="mt-4 space-y-3">
        @forelse ($requests as $request)
            @php($info = $levels[$request->service_type_id][$request->preferred_date->format('Y-m-d')] ?? null)
            <a href="{{ route('admin.bookings.show', $request) }}" class="card-link flex items-center gap-3">
                <span class="tile-icon shrink-0"><x-icon :name="$request->serviceType->icon()" class="h-7 w-7" /></span>
                <span class="min-w-0 flex-1">
                    <span class="flex items-start justify-between gap-2">
                        <span class="truncate text-lg font-bold">{{ $request->customer->full_name }}</span>
                        <span class="shrink-0 text-sm font-semibold text-slate-500">{{ $request->created_at->diffForHumans(short: true) }}</span>
                    </span>
                    <span class="block text-slate-700">{{ $request->serviceType->type_name }} · {{ $request->units_count }} {{ Str::plural('unit', $request->units_count) }} · {{ $request->area->area_name }}</span>
                    <span class="mt-1 flex flex-wrap items-center gap-2">
                        <span class="badge bg-slate-100 text-slate-800"><x-icon name="calendar" class="h-4 w-4" /> {{ $request->preferred_date->format('D, M j') }}</span>
                        @if ($info)
                            <span class="badge {{ $info['level']->classes() }} border">{{ $info['level']->label() }}</span>
                        @endif
                        @if ($request->source->value !== 'link')
                            <span class="badge bg-slate-100 text-slate-700">{{ $request->source->label() }}</span>
                        @endif
                    </span>
                </span>
                <x-icon name="chevron-right" class="text-slate-400" />
            </a>
        @empty
            <div class="card py-10 text-center">
                <x-icon name="check" class="mx-auto h-10 w-10 text-emerald-600" />
                <p class="mt-2 font-semibold text-slate-700">{{ $tab === 'waitlist' ? 'Nobody is waiting.' : 'All caught up!' }}</p>
            </div>
        @endforelse
    </div>

    <div class="mt-4">{{ $requests->links() }}</div>
@endsection
