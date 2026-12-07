@extends('layouts.public')

@section('title', 'Privacy request received')

@section('content')
    <h1 class="text-2xl font-semibold">Request received</h1>
    <p class="mt-2 text-slate-700">Your privacy request code is</p>
    <p class="mt-2 inline-block rounded-xl border-2 border-slate-300 bg-white px-5 py-2 font-mono text-2xl font-semibold tracking-wider">{{ $code }}</p>
    <p class="mt-4 text-slate-700">
        The shop will call the mobile number you gave to confirm your identity, then act on your request.
        If you do not hear from us within {{ config('cooltek.privacy.response_days') }} days, call the shop and give this code.
    </p>
    <a href="{{ route('booking.create') }}" class="btn btn-secondary mt-6 w-full">Back to booking</a>
@endsection
