<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#ffffff" data-light="#ffffff" data-dark="#111a27">
    <meta name="description" content="Book aircon cleaning, repair and installation with {{ config('cooltek.business.name') }} in Tagum City. No account needed.">
    <title>@yield('title') · Cooltek · {{ config('cooltek.business.short_name') }}</title>
    @if (config('cooltek.demo.enabled'))
        <meta name="robots" content="noindex, nofollow">
    @endif
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @include('partials.js-flag')
    @include('partials.font-preload')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.extras')
</head>
@php($phone = config('cooltek.business.phone'))
<body class="flex min-h-screen flex-col bg-white font-sans text-ink antialiased">
    <a href="#main" class="skip-link">Skip to main content</a>
    @include('partials.demo-banner')

    <header class="site-header">
        <div class="mx-auto flex h-16 max-w-xl items-center justify-between gap-3 px-4">
            <a href="{{ route('home') }}" class="flex min-w-0 items-center gap-2.5 rounded-lg" @if (request()->routeIs('home')) aria-current="page" @endif>
                @include('partials.logo')
                <span class="leading-tight">
                    <span class="block text-lg font-semibold tracking-tight">Cooltek</span>
                    <span class="block text-xs text-slate-600">{{ config('cooltek.business.short_name') }}<span class="hidden sm:inline"> · Tagum City</span></span>
                </span>
            </a>
            <div class="flex shrink-0 items-center gap-1.5">
                @include('partials.theme-toggle')
                @if ($phone)
                    <a href="tel:{{ preg_replace('/\D/', '', $phone) }}" class="btn btn-soft btn-sm">
                        <x-icon name="phone" class="h-5 w-5" /> Call
                    </a>
                @endif
            </div>
        </div>
    </header>

    @yield('hero')

    <main id="main" class="page page-part mx-auto w-full max-w-xl flex-1 px-4 pt-6 pb-12" tabindex="-1">
        @include('partials.flash')
        @yield('content')
    </main>

    @include('partials.footer')
    @include('partials.cookie-notice')
</body>
</html>
