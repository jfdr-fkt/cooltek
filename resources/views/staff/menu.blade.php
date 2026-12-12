@extends('layouts.staff')

@section('title', __('More'))

@use('App\Support\StaffNavigation')

@section('content')
    @php($user = auth()->user())

    <div class="card flex items-center gap-4">
        <span class="flex h-14 w-14 items-center justify-center rounded-full bg-brand-50 text-2xl font-semibold text-brand-700" aria-hidden="true">{{ mb_substr($user->firstName(), 0, 1) }}</span>
        <div>
            <h1 class="text-xl font-semibold">{{ $user->full_name }}</h1>
            <p class="text-slate-600">{{ $user->role->label() }}</p>
        </div>
    </div>

    @include('partials.install-app', ['class' => 'mt-4'])

    {{-- The same list as the computer's sidebar (App\Support\StaffNavigation). --}}
    @foreach (StaffNavigation::for($user)['sections'] as $section)
        <h2 class="section-title mt-6">{{ $section['title'] }}</h2>
        <ul class="list stagger">
            @foreach ($section['items'] as $item)
                <li>
                    <a href="{{ route($item['route']) }}" class="list-row">
                        <span class="list-icon"><x-icon :name="$item['icon']" /></span>
                        <span class="flex-1 font-medium">{{ $item['label'] }}</span>
                        <x-icon name="chevron-right" class="text-slate-400" />
                    </a>
                </li>
            @endforeach
            @if ($loop->last)
                <li>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="list-row text-rose-800">
                            <span class="list-icon bg-rose-50 text-rose-700"><x-icon name="logout" /></span>
                            <span class="flex-1 font-medium">{{ __('Log out') }}</span>
                        </button>
                    </form>
                </li>
            @endif
        </ul>
    @endforeach
@endsection
