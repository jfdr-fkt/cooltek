<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#1b3b64">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · Cooltek Staff</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    @include('partials.js-flag')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
@php
    $user = auth()->user();
    $showNav = ! $user->must_change_password;
    $tabs = $user->isAdmin()
        ? [
            ['route' => 'admin.today', 'match' => ['admin.today'], 'label' => 'Today', 'icon' => 'home'],
            ['route' => 'admin.requests.index', 'match' => ['admin.requests.*', 'admin.bookings.show'], 'label' => 'Requests', 'icon' => 'inbox', 'count' => $pendingRequestCount ?? 0],
            ['route' => 'admin.schedule', 'match' => ['admin.schedule'], 'label' => 'Schedule', 'icon' => 'calendar'],
            ['route' => 'menu', 'match' => ['menu', 'admin.settings*', 'admin.staff.*', 'admin.media.*', 'admin.activity', 'admin.data-requests.*', 'admin.bookings.create', 'tech.jobs.*', 'password.*'], 'label' => 'More', 'icon' => 'menu'],
        ]
        : [
            ['route' => 'tech.jobs.index', 'match' => ['tech.jobs.*'], 'label' => 'My jobs', 'icon' => 'clipboard'],
            ['route' => 'menu', 'match' => ['menu', 'password.*'], 'label' => 'More', 'icon' => 'menu'],
        ];
@endphp
<body class="flex min-h-screen flex-col font-sans text-slate-900 antialiased">
    <a href="#main" class="skip-link">Skip to main content</a>
    @include('partials.demo-banner')

    <header class="sticky top-0 z-30 bg-brand-900/95 text-white shadow-lg backdrop-blur">
        <div class="mx-auto flex max-w-3xl items-center justify-between gap-3 px-4 py-2.5">
            <a href="{{ $user->isAdmin() ? route('admin.today') : route('tech.jobs.index') }}" class="flex items-center gap-2.5 rounded-lg">
                @include('partials.logo')
                <span class="text-lg font-extrabold">Cooltek</span>
            </a>
            @if ($showNav)
                <a href="{{ route('menu') }}" class="flex items-center gap-2 rounded-full bg-white/10 py-1 pr-3 pl-1 font-semibold hover:bg-white/20">
                    <span class="flex h-8 w-8 items-center justify-center rounded-full bg-white font-bold text-brand-800" aria-hidden="true">{{ mb_substr($user->firstName(), 0, 1) }}</span>
                    <span>{{ $user->firstName() }}</span>
                </a>
            @endif
        </div>
    </header>

    <main id="main" @class(['mx-auto w-full max-w-3xl flex-1 px-4 pt-4', 'pb-28' => $showNav, 'pb-8' => ! $showNav]) tabindex="-1">
        @include('partials.flash')
        @yield('content')
    </main>

    @if ($showNav)
        <nav aria-label="Main" class="bottom-nav">
            <ul class="mx-auto flex max-w-3xl">
                @foreach ($tabs as $tab)
                    @php($active = request()->routeIs(...$tab['match']))
                    <li class="flex flex-1">
                        <a href="{{ route($tab['route']) }}" class="bottom-nav-item" @if ($active) aria-current="page" @endif>
                            <span class="nav-pill">
                                <x-icon :name="$tab['icon']" class="h-6 w-6" />
                                @if (! empty($tab['count']))
                                    <span class="count-dot absolute -top-1.5 right-1 ring-2 ring-white">{{ $tab['count'] > 99 ? '99+' : $tab['count'] }}</span>
                                @endif
                            </span>
                            {{ $tab['label'] }}
                            @if (! empty($tab['count']))
                                <span class="sr-only">({{ $tab['count'] }} new)</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    @endif
</body>
</html>
