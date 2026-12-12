@extends('layouts.staff')

@section('title', __('Privacy requests'))

@section('content')
    <x-back :href="route('menu')" :label="__('More')" class="lg:hidden" />
    <h1 class="text-2xl font-semibold">{{ __('Privacy requests') }}</h1>

    <nav aria-label="{{ __('Request status') }}" class="seg mt-4" data-current-group="slide">
        @foreach (['pending' => __('Pending'), 'completed' => __('Done'), 'rejected' => __('Rejected')] as $value => $label)
            <a href="{{ route('admin.data-requests.index', ['status' => $value]) }}" class="seg-item"
               @if ($status === $value) aria-current="page" @endif>{{ $label }}</a>
        @endforeach
    </nav>

    <ul class="stagger mt-4 space-y-3">
        @forelse ($requests as $request)
            <li>
                <a href="{{ route('admin.data-requests.show', $request) }}" class="card-link">
                    <div class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-semibold">{{ $request->request_type->label() }}</p>
                            <p class="text-sm text-slate-700">{{ $request->full_name }} {{ __('· received :day', ['day' => $request->created_at->translatedFormat('M j, Y')]) }}</p>
                            <p class="text-xs text-slate-600">{{ $request->customer_id ? __('Matches a customer record') : __('No matching customer record') }}</p>
                        </div>
                        <div class="text-right">
                            <span class="badge {{ $request->status->badgeClasses() }}">{{ $request->status->label() }}</span>
                            <span class="mt-1 block font-mono text-xs text-slate-600">{{ $request->reference_code }}</span>
                        </div>
                    </div>
                </a>
            </li>
        @empty
            <li class="card text-slate-700">{{ match ($status) { 'completed' => __('No completed requests.'), 'rejected' => __('No rejected requests.'), default => __('No pending requests.') } }}</li>
        @endforelse
    </ul>

    <div class="mt-4">{{ $requests->links() }}</div>
@endsection
