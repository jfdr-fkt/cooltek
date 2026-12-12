<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#ffffff" data-light="#ffffff" data-dark="#111a27">
    <meta name="description" content="Book aircon cleaning, repair and installation with {{ config('cooltek.business.name') }} in Tagum City. No account needed.">
    <title>@yield('title') · Cooltek · {{ config('cooltek.business.short_name') }}</title>
    @if (config('cooltek.demo.enabled'))
        <meta name="robots" content="noindex, nofollow">
    @endif
    @stack('head')
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    {{-- The staff login installs as the staff app (@section('manifest')); every other page as the customer one. --}}
    @include('partials.app-meta', [
        'manifest' => trim($__env->yieldContent('manifest')) ?: 'manifest.webmanifest',
        'appTitle' => trim($__env->yieldContent('appTitle')) ?: 'Cooltek',
    ])
    @include('partials.js-flag')
    @include('partials.script-text')
    @include('partials.font-preload')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.extras')
</head>
@use('App\Support\StaffApp')
@php
    $phone = config('cooltek.business.phone');
    // Staff pages (the login, @section('staff')) leave out the customer links, the Call button and
    // the footer; inside the staff app the cookie notice is left out too.
    $staffPage = View::hasSection('staff');
    $inApp = StaffApp::inApp();
    // Pages laid out for big screens (the home page) ask for room with @section('wide', true).
    $wide = View::hasSection('wide');
    $navLinks = [
        ['route' => 'booking.create', 'label' => __('Book a service')],
        ['route' => 'track.create', 'label' => __('Track my booking')],
    ];
@endphp
<body class="flex min-h-screen flex-col bg-white font-sans text-ink antialiased">
    <a href="#main" class="skip-link">{{ __('Skip to main content') }}</a>
    @include('partials.demo-banner')

    <header class="site-header">
        <div class="mx-auto flex h-16 max-w-xl items-center justify-between gap-3 px-4 lg:max-w-6xl lg:px-6">
            <a href="{{ $inApp ? route('login') : route('home') }}" class="flex min-w-0 items-center gap-2.5 rounded-lg" @if (request()->routeIs('home')) aria-current="page" @endif>
                @include('partials.logo')
                <span class="text-lg font-semibold tracking-tight">Cooltek</span>
            </a>
            {{-- Computers: the main places one click away (phones reach them from the page itself). --}}
            @unless ($staffPage)
                <nav aria-label="{{ __('Main') }}" class="hidden lg:block">
                    <ul class="flex items-center gap-1">
                        @foreach ($navLinks as $link)
                            <li>
                                <a href="{{ route($link['route']) }}" class="top-link" @if (request()->routeIs($link['route'])) aria-current="page" @endif>{{ $link['label'] }}</a>
                            </li>
                        @endforeach
                    </ul>
                </nav>
            @endunless
            <div class="flex shrink-0 items-center gap-1">
                @include('partials.language-switch')
                @include('partials.theme-toggle')
                @if ($phone && ! $staffPage)
                    <a href="tel:{{ preg_replace('/\D/', '', $phone) }}" class="btn btn-soft btn-sm">
                        <x-icon name="phone" class="h-5 w-5" /> <span class="max-[399px]:sr-only">{{ __('Call') }}</span>
                    </a>
                @endif
            </div>
        </div>
    </header>

    @yield('hero')

    <main id="main" @class(['page page-part mx-auto w-full max-w-xl flex-1 px-4 pt-6 pb-12', 'lg:max-w-6xl lg:px-6 lg:pb-20' => $wide]) tabindex="-1">
        @include('partials.flash')
        @yield('content')
    </main>

    @unless ($inApp || $staffPage)
        @include('partials.footer')
    @endunless
    @unless ($inApp)
        @include('partials.cookie-notice')
    @endunless
</body>
</html>
