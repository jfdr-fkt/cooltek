@extends('layouts.public')

@section('title', 'Request received')

@section('content')
    <div class="card text-center">
        <div class="mx-auto flex h-20 w-20 items-center justify-center rounded-full bg-emerald-100 text-emerald-700">
            <x-icon name="check" class="h-11 w-11" />
        </div>
        <h1 class="mt-3 text-2xl font-extrabold">Request sent!</h1>
        <p class="mt-1 text-slate-700">{{ $booking->status->customerMessage() }}</p>

        <div class="mt-5 rounded-2xl bg-slate-100 p-4">
            <p class="font-semibold text-slate-700">Your booking code</p>
            <p class="mt-1 font-mono text-4xl font-extrabold tracking-widest text-brand-800">{{ $booking->reference_code }}</p>
            <button type="button" class="btn btn-sm btn-soft mt-3" data-copy="{{ $booking->reference_code }}" hidden>
                <x-icon name="copy" class="h-5 w-5" /> <span data-copy-label>Copy code</span>
            </button>
        </div>
        <p class="mt-3 font-semibold text-amber-900">Take a screenshot or save this code.</p>
    </div>

    <div class="card mt-4">
        <ul class="space-y-3">
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon :name="$booking->serviceType->icon()" /></span>
                <span class="font-semibold">{{ $booking->serviceType->type_name }} · {{ $booking->units_count }} {{ Str::plural('unit', $booking->units_count) }}</span>
            </li>
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon name="calendar" /></span>
                <span class="font-semibold">{{ $booking->preferred_date->format('l, F j') }}</span>
            </li>
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon name="map-pin" /></span>
                <span class="font-semibold">{{ $booking->area->area_name }}</span>
            </li>
        </ul>
    </div>

    <div class="mt-5 grid gap-3">
        <a href="{{ route('track.show') }}" class="btn btn-primary btn-lg">See my booking</a>
        <a href="{{ route('booking.create') }}" class="btn btn-secondary">Book another</a>
    </div>
@endsection
