@use('App\Support\StaffApp')
@use('App\Support\StaffNavigation')
@php
    $user = auth()->user();
    $showNav = ! $user->must_change_password;
    $nav = StaffNavigation::for($user, $pendingRequestCount ?? 0);
    // Phones: the main pages as tabs, everything else under "More". Computers: all of it in the sidebar.
    $tabs = [...$nav['tabs'], ['route' => 'menu', 'match' => StaffNavigation::morePatterns($nav), 'label' => __('More'), 'icon' => 'menu']];
    // The tab this page belongs to: lets the tab bar highlight stay still between pages of one tab (partials/js-flag).
    $activeTab = $showNav ? collect($tabs)->first(fn (array $tab): bool => request()->routeIs(...$tab['match']))['route'] ?? null : null;
    // Dashboards and tables ask for more room (@section('wide', true)); forms and detail pages stay narrow.
    $wide = View::hasSection('wide');
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" class="staff-app" @if ($activeTab) data-tab="{{ $activeTab }}" @endif>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#ffffff" data-light="#ffffff" data-dark="#111a27">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') {{ __('· Cooltek Staff') }}</title>
    <link rel="icon" href="{{ asset('favicon.svg') }}" type="image/svg+xml">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    @include('partials.app-meta', ['manifest' => 'staff.webmanifest', 'appTitle' => 'Cooltek Staff'])
    @include('partials.js-flag')
    @include('partials.script-text')
    @include('partials.font-preload')
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @include('partials.extras')
</head>
{{-- In the staff app, app.js hands the app's push token to the server when it has changed, reports what
     the phone allows, and hands the app its coming alarms to keep as backups (initStaffApp). --}}
<body class="flex min-h-screen flex-col bg-canvas font-sans text-ink antialiased" @if (StaffApp::inApp()) data-app-register="{{ route('alarms.app') }}" data-app-token="{{ StaffApp::tokenFingerprint($user->app_push_token_hash) }}" data-app-check-in="{{ route('alarms.check-in') }}" @endif>
    <a href="#main" class="skip-link">{{ __('Skip to main content') }}</a>
    @include('partials.demo-banner')

    <header class="site-header">
        <div class="mx-auto flex h-15 max-w-3xl items-center justify-between gap-3 px-4 lg:max-w-none lg:px-6">
            <a href="{{ $user->isAdmin() ? route('admin.today') : route('tech.jobs.index') }}" class="flex items-center gap-2.5 rounded-lg">
                @include('partials.logo')
                <span class="text-lg font-semibold tracking-tight">Cooltek</span>
                <span class="rounded-md bg-slate-100 px-1.5 py-0.5 text-xs font-medium text-slate-600">{{ __('Staff') }}</span>
            </a>
            {{-- One way to each place: account pages are under More (phones) or in the sidebar (computers). --}}
            <div class="flex shrink-0 items-center gap-1">
                @include('partials.language-switch')
                @include('partials.theme-toggle')
            </div>
        </div>
    </header>

    {{-- Phones: the tab bar, fixed to the bottom of the screen. It comes before the page content in the
         HTML so a slow phone has it in place from the first frame: a quick tap where the tabs will be
         must not land on a card that is drawn there for a moment while the rest of the page loads. --}}
    @if ($showNav)
        <nav aria-label="{{ __('Main') }}" class="bottom-nav lg:hidden">
            <ul class="mx-auto flex max-w-3xl" data-current-group="slide">
                @foreach ($tabs as $tab)
                    <li class="flex flex-1">
                        <a href="{{ route($tab['route']) }}" class="bottom-nav-item" data-tab="{{ $tab['route'] }}" @if ($tab['route'] === $activeTab) aria-current="page" @endif>
                            <span class="nav-pill" data-highlight>
                                <x-icon :name="$tab['icon']" class="h-6 w-6" />
                                @if (! empty($tab['count']))
                                    <span class="count-dot absolute -top-1.5 right-0.5 ring-2 ring-white">{{ $tab['count'] > 99 ? '99+' : $tab['count'] }}</span>
                                @endif
                            </span>
                            {{ $tab['label'] }}
                            @if (! empty($tab['count']))
                                <span class="sr-only">{{ __('(:count new)', ['count' => $tab['count']]) }}</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
        </nav>
    @endif

    <div class="flex flex-1">
        @if ($showNav)
            {{-- Computers: every page one click away. Hidden on phones, which use the tabs below. --}}
            <aside class="side-nav hidden lg:block">
                <nav aria-label="{{ __('Main') }}" class="flex min-h-full flex-col gap-6 px-3 py-5">
                    <ul class="space-y-1">
                        @foreach ($nav['tabs'] as $tab)
                            <li>
                                <a href="{{ route($tab['route']) }}" class="side-link" @if (request()->routeIs(...$tab['match'])) aria-current="page" @endif>
                                    <x-icon :name="$tab['icon']" class="h-5 w-5" />
                                    <span class="flex-1">{{ $tab['short'] }}</span>
                                    @if (! empty($tab['count']))
                                        <span class="count-dot">{{ $tab['count'] > 99 ? '99+' : $tab['count'] }}</span>
                                        <span class="sr-only">{{ __('new') }}</span>
                                    @endif
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @foreach ($nav['sections'] as $section)
                        <div>
                            <p class="side-title">{{ $section['title'] }}</p>
                            <ul class="mt-1.5 space-y-1">
                                @foreach ($section['items'] as $item)
                                    <li>
                                        <a href="{{ route($item['route']) }}" class="side-link" @if (request()->routeIs(...$item['match'])) aria-current="page" @endif>
                                            <x-icon :name="$item['icon']" class="h-5 w-5" />
                                            <span class="flex-1">{{ $item['short'] }}</span>
                                        </a>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                    <form method="POST" action="{{ route('logout') }}" class="mt-auto border-t border-line pt-3">
                        @csrf
                        <p class="px-3 pb-2 text-sm text-slate-600">{{ $user->full_name }}</p>
                        <button type="submit" class="side-link w-full text-rose-800"><x-icon name="logout" class="h-5 w-5" /> {{ __('Log out') }}</button>
                    </form>
                </nav>
            </aside>
        @endif

        <main id="main" @class([
            'page page-part mx-auto w-full min-w-0 flex-1 px-4 pt-5 lg:px-8 lg:pt-8',
            'max-w-6xl' => $wide,
            'max-w-3xl' => ! $wide,
            'pb-28 lg:pb-12' => $showNav,
            'pb-10' => ! $showNav,
        ]) tabindex="-1">
            @include('partials.flash')
            @if ($showNav && StaffApp::inApp() && ! request()->routeIs('alarms.edit'))
                {{-- app.js (checkInWithApp) shows this while the phone still blocks something an alarm needs. --}}
                <a href="{{ route('alarms.edit') }}" class="mb-4 flex items-center gap-3 rounded-2xl bg-amber-50 p-4 text-amber-950 ring-1 ring-amber-200" data-app-setup hidden>
                    <x-icon name="alert" class="shrink-0 text-amber-700" />
                    <span class="min-w-0 flex-1"><span class="font-semibold">{{ __('Job alarms may not ring on this phone.') }}</span> <span data-app-setup-left></span></span>
                    <x-icon name="chevron-right" class="shrink-0" />
                </a>
            @endif
            @yield('content')
        </main>
    </div>
</body>
</html>
