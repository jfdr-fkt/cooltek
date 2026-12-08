@extends('layouts.staff')

@section('title', 'More')

@section('content')
    @php($user = auth()->user())

    <div class="card flex items-center gap-4">
        <span class="flex h-14 w-14 items-center justify-center rounded-full bg-brand-50 text-2xl font-semibold text-brand-700" aria-hidden="true">{{ mb_substr($user->firstName(), 0, 1) }}</span>
        <div>
            <h1 class="text-xl font-semibold">{{ $user->full_name }}</h1>
            <p class="text-slate-600">{{ $user->role->label() }}</p>
        </div>
    </div>

    @if ($user->isAdmin())
        <h2 class="section-title mt-6">Bookings</h2>
        <ul class="list stagger">
            <li>
                <a href="{{ route('admin.bookings.create') }}" class="list-row">
                    <span class="list-icon"><x-icon name="plus" /></span>
                    <span class="flex-1 font-medium">New booking from a call or Messenger</span>
                    <x-icon name="chevron-right" class="text-slate-400" />
                </a>
            </li>
            <li>
                <a href="{{ route('tech.jobs.index') }}" class="list-row">
                    <span class="list-icon"><x-icon name="clipboard" /></span>
                    <span class="flex-1 font-medium">My assigned jobs</span>
                    <x-icon name="chevron-right" class="text-slate-400" />
                </a>
            </li>
        </ul>

        <h2 class="section-title mt-6">Shop</h2>
        <ul class="list stagger">
            <li>
                <a href="{{ route('admin.media.index') }}" class="list-row">
                    <span class="list-icon"><x-icon name="image" /></span>
                    <span class="flex-1 font-medium">Photos &amp; videos on the website</span>
                    <x-icon name="chevron-right" class="text-slate-400" />
                </a>
            </li>
            <li>
                <a href="{{ route('admin.flyer') }}" class="list-row">
                    <span class="list-icon"><x-icon name="qr" /></span>
                    <span class="flex-1 font-medium">QR code for flyers</span>
                    <x-icon name="chevron-right" class="text-slate-400" />
                </a>
            </li>
            <li>
                <a href="{{ route('admin.stickers.index') }}" class="list-row">
                    <span class="list-icon"><x-icon name="aircon" /></span>
                    <span class="flex-1 font-medium">QR stickers for aircons</span>
                    <x-icon name="chevron-right" class="text-slate-400" />
                </a>
            </li>
            <li>
                <a href="{{ route('admin.settings') }}" class="list-row">
                    <span class="list-icon"><x-icon name="sliders" /></span>
                    <span class="flex-1 font-medium">Services, towns and busy days</span>
                    <x-icon name="chevron-right" class="text-slate-400" />
                </a>
            </li>
            <li>
                <a href="{{ route('admin.staff.index') }}" class="list-row">
                    <span class="list-icon"><x-icon name="users" /></span>
                    <span class="flex-1 font-medium">Staff accounts</span>
                    <x-icon name="chevron-right" class="text-slate-400" />
                </a>
            </li>
            <li>
                <a href="{{ route('admin.data-requests.index') }}" class="list-row">
                    <span class="list-icon"><x-icon name="shield" /></span>
                    <span class="flex-1 font-medium">Privacy requests</span>
                    <x-icon name="chevron-right" class="text-slate-400" />
                </a>
            </li>
            <li>
                <a href="{{ route('admin.activity') }}" class="list-row">
                    <span class="list-icon"><x-icon name="list" /></span>
                    <span class="flex-1 font-medium">Activity log</span>
                    <x-icon name="chevron-right" class="text-slate-400" />
                </a>
            </li>
        </ul>
    @endif

    <h2 class="section-title mt-6">Account</h2>
    <ul class="list stagger">
        <li>
            <a href="{{ route('password.edit') }}" class="list-row">
                <span class="list-icon"><x-icon name="lock" /></span>
                <span class="flex-1 font-medium">Change password</span>
                <x-icon name="chevron-right" class="text-slate-400" />
            </a>
        </li>
        <li>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="list-row text-rose-800">
                    <span class="list-icon bg-rose-50 text-rose-700"><x-icon name="logout" /></span>
                    <span class="flex-1 font-medium">Log out</span>
                </button>
            </form>
        </li>
    </ul>
@endsection
