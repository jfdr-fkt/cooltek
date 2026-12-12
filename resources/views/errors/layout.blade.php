<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('title') {{ __('· Cooltek') }}</title>
    @include('partials.js-flag')
    @vite(['resources/css/app.css'])
</head>
<body class="flex min-h-screen items-center justify-center bg-slate-50 p-6 font-sans text-slate-900">
    <main class="page w-full max-w-md text-center">
        <p class="text-6xl font-semibold text-brand-800">@yield('code')</p>
        <h1 class="mt-3 text-2xl font-semibold">@yield('title')</h1>
        <p class="mt-2 text-slate-700">@yield('message')</p>
        <div class="mt-6 grid gap-2">
            <a href="{{ url('/') }}" class="btn btn-primary">{{ __('Go to the booking page') }}</a>
            @yield('extra')
        </div>
    </main>
</body>
</html>
