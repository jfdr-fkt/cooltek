@extends('layouts.staff')

@section('title', __('QR code for flyers'))

@section('content')
    <x-back :href="route('menu')" :label="__('More')" class="lg:hidden" />
    <h1 class="text-2xl font-semibold">{{ __('QR code for flyers') }}</h1>
    <p class="mt-1 text-slate-600">{{ __('Put it on flyers and posters. Scanning it opens the website, where people see the services and book.') }}</p>

    {{-- A ready flyer: what "Print this flyer" puts on paper. The code is drawn by the server (App\Support\FlyerQr). --}}
    <section class="card mx-auto mt-4 max-w-sm text-center" aria-labelledby="flyer-heading" data-print-area>
        <h2 id="flyer-heading" class="text-lg leading-snug font-semibold">{{ config('cooltek.business.name') }}</h2>
        @if ($services->isNotEmpty())
            <p class="mt-1 text-slate-600">{{ $services->join(' · ') }}</p>
        @endif
        <div class="mx-auto mt-4 w-56 max-w-full">{!! $qr !!}</div>
        <p class="mt-3 text-lg font-semibold">{{ __('Scan to book online') }}</p>
        <p class="font-mono text-sm break-all text-slate-600">{{ $url }}</p>
    </section>

    <div class="mt-4 grid gap-2 sm:grid-cols-2">
        <a href="{{ route('admin.flyer.download', 'svg') }}" class="btn btn-primary" download><x-icon name="download" /> {{ __('For print shops (SVG)') }}</a>
        <a href="{{ route('admin.flyer.download', 'png') }}" class="btn btn-secondary" download><x-icon name="download" /> {{ __('Picture (PNG)') }}</a>
        <button type="button" class="btn btn-secondary js-only sm:col-span-2" data-print><x-icon name="printer" /> {{ __('Print this flyer') }}</button>
    </div>

    <ul class="mt-4 list-disc space-y-1 pl-5 text-sm text-slate-600">
        <li>{{ __('Scan it with your own phone before printing many copies.') }}</li>
        <li>{{ __('Print the code at least 3 cm wide, dark on a light background, with a white border around it.') }}</li>
        <li>{{ __('The code opens :url. If the website moves to another address, download and print a new one.', ['url' => $url]) }}</li>
    </ul>
@endsection
