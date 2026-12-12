{{-- Shown by the service worker (public/sw.js) when a page cannot load: no signal, no booking. --}}
@extends('errors.layout')

@section('code', 'Offline')
@section('title', __('No connection'))
@section('message', 'Your phone is offline. Check your mobile data or Wi-Fi, then try again.')

@section('extra')
    @if (config('cooltek.business.phone'))
        <a href="tel:{{ preg_replace('/\D/', '', config('cooltek.business.phone')) }}" class="btn btn-secondary">
            <x-icon name="phone" /> {{ __('Call :phone', ['phone' => config('cooltek.business.phone')]) }}
        </a>
    @endif
@endsection
