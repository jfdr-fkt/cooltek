@extends('layouts.staff')

@section('title', 'Activity log')

@section('content')
    <x-back :href="route('menu')" label="More" class="lg:hidden" />
    <h1 class="text-2xl font-semibold">Activity log</h1>

    <form method="GET" action="{{ route('admin.activity') }}" class="card mt-4 grid grid-cols-2 gap-3 md:grid-cols-4">
        <div>
            <label for="date" class="label">Date</label>
            <input type="date" id="date" name="date" class="input" value="{{ $filters['date'] ?? '' }}">
        </div>
        <div>
            <label for="user_id" class="label">User</label>
            <x-select id="user_id" name="user_id" class="input">
                <option value="">Everyone</option>
                @foreach ($users as $u)
                    <option value="{{ $u->user_id }}" @selected((int) ($filters['user_id'] ?? 0) === $u->user_id)>{{ $u->full_name }}</option>
                @endforeach
            </x-select>
        </div>
        <div>
            <label for="module" class="label">Area</label>
            <x-select id="module" name="module" class="input">
                <option value="">All</option>
                @foreach ($modules as $module)
                    <option value="{{ $module }}" @selected(($filters['module'] ?? '') === $module)>{{ ucfirst($module) }}</option>
                @endforeach
            </x-select>
        </div>
        <div class="col-span-2 flex items-end gap-2 md:col-span-1">
            <button type="submit" class="btn btn-primary flex-1">Filter</button>
            <a href="{{ route('admin.activity') }}" class="btn btn-secondary">Clear</a>
        </div>
    </form>

    <ul class="stagger mt-4 space-y-2">
        @forelse ($logs as $log)
            <li class="card py-3">
                <div class="flex flex-wrap items-baseline justify-between gap-2">
                    <span class="font-semibold">{{ str_replace(['.', '_'], [' · ', ' '], $log->action) }}</span>
                    <time class="text-xs text-slate-600" datetime="{{ $log->logged_at->toIso8601String() }}">{{ $log->logged_at->format('M j, Y g:i:s A') }}</time>
                </div>
                <p class="text-sm text-slate-700">
                    {{ $log->user?->full_name ?? 'Customer or system' }}
                    · {{ ucfirst($log->module) }}{{ $log->record_id ? ' #'.$log->record_id : '' }}
                    @if ($log->ip_address)
                        · <span class="font-mono text-xs">{{ $log->ip_address }}</span>
                    @endif
                </p>
                @if ($log->old_value || $log->new_value)
                    <details class="mt-1 text-xs">
                        <summary class="cursor-pointer text-brand-700">Details</summary>
                        @if ($log->old_value)
                            <p class="mt-1"><span class="font-semibold">Before:</span> <code class="break-all">{{ $log->old_value }}</code></p>
                        @endif
                        @if ($log->new_value)
                            <p class="mt-1"><span class="font-semibold">After:</span> <code class="break-all">{{ $log->new_value }}</code></p>
                        @endif
                    </details>
                @endif
            </li>
        @empty
            <li class="card text-slate-700">No activity found.</li>
        @endforelse
    </ul>

    <div class="mt-4">{{ $logs->links() }}</div>
@endsection
