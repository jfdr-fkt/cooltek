<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1b3b64">
    <meta name="description" content="Book aircon cleaning, repair and installation with {{ config('cooltek.business.name') }} in Tagum City. No account needed.">
    <title>@yield('title') · Cooltek · {{ config('cooltek.business.short_name') }}</title>
    @if (config('cooltek.demo.enabled'))
        <meta name="robots" content="noindex, nofollow">
    @endif
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @include('partials.js-flag')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $phone = config('cooltek.business.phone');
    $tabs = [
        ['route' => 'home', 'match' => 'home', 'label' => 'Home', 'icon' => 'home'],
        ['route' => 'booking.create', 'match' => 'booking.*', 'label' => 'Book', 'icon' => 'calendar'],
        ['route' => 'track.create', 'match' => 'track.*', 'label' => 'Track', 'icon' => 'search'],
    ];
    $showTabs = request()->routeIs('home', 'booking.*', 'track.*');
@endphp
<body class="flex min-h-screen flex-col font-sans text-slate-900 antialiased">
    <a href="#main" class="skip-link">Skip to main content</a>
    @include('partials.demo-banner')

    <header class="bg-brand-800 text-white">
        <div class="mx-auto flex max-w-xl items-center justify-between gap-3 px-4 pt-3 pb-2">
            <a href="{{ route('home') }}" class="flex items-center gap-2.5 rounded-lg">
                @include('partials.logo')
                <span class="leading-tight">
                    <span class="block text-lg font-extrabold">Cooltek</span>
                    <span class="block text-sm text-brand-100">{{ config('cooltek.business.short_name') }} · Tagum City</span>
                </span>
            </a>
            @if ($phone)
                <a href="tel:{{ preg_replace('/\D/', '', $phone) }}" class="btn btn-sm bg-white text-brand-800 hover:bg-brand-50">
                    <x-icon name="phone" class="h-5 w-5" />
                    Call
                </a>
            @endif
        </div>

        @if ($showTabs)
            <nav aria-label="Customer pages" class="mx-auto max-w-xl px-4 pb-3">
                <div class="grid grid-cols-3 gap-1 rounded-2xl bg-white/10 p-1">
                    @foreach ($tabs as $tab)
                        @php($active = request()->routeIs($tab['match']))
                        <a href="{{ route($tab['route']) }}" @if ($active) aria-current="page" @endif
                           @class(['flex min-h-12 items-center justify-center gap-2 rounded-xl font-bold', 'bg-white text-brand-800' => $active, 'text-white hover:bg-white/10' => ! $active])>
                            <x-icon :name="$tab['icon']" class="h-5 w-5" /> {{ $tab['label'] }}
                        </a>
                    @endforeach
                </div>
            </nav>
        @endif
    </header>

    @yield('hero')

    <main id="main" class="mx-auto w-full max-w-xl flex-1 px-4 py-5" tabindex="-1">
        @include('partials.flash')
        @yield('content')
    </main>

    @include('partials.footer')
    @include('partials.cookie-notice')
</body>
</html>
