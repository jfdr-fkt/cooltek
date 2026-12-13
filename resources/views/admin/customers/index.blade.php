@extends('layouts.staff')

@section('title', __('Customers'))

@section('content')
    <x-back :href="route('menu')" :label="__('More')" class="lg:hidden" />
    <h1 class="text-2xl font-semibold">{{ __('Customers') }}</h1>

    {{-- Numbers and addresses are encrypted: a name matches in part, a mobile number only in full. --}}
    <form method="GET" action="{{ route('admin.customers.index') }}" role="search" class="mt-4 flex gap-2">
        <label for="q" class="sr-only">{{ __('Search customers') }}</label>
        <input type="search" id="q" name="q" class="input min-w-0 flex-1" maxlength="100" value="{{ $search }}"
               placeholder="{{ __('Name or whole mobile number') }}" autocomplete="off" enterkeyhint="search">
        <button type="submit" class="btn btn-primary"><x-icon name="search" /><span class="sr-only">{{ __('Search') }}</span></button>
    </form>
    @if ($search !== '')
        <p class="mt-2 text-sm text-slate-600">
            {{ __('Results for: :search', ['search' => $search]) }}
            <a href="{{ route('admin.customers.index') }}" class="link">{{ __('Show all') }}</a>
        </p>
    @endif

    <div class="stagger mt-4 space-y-2.5">
        @forelse ($customers as $customer)
            <a href="{{ route('admin.customers.show', $customer) }}" class="card-link flex items-center gap-3">
                <span class="min-w-0 flex-1">
                    <span class="block text-[1.0625rem] leading-snug font-semibold">{{ $customer->full_name }}</span>
                    <span class="mt-0.5 block text-slate-600">
                        {{ $customer->area->area_name }} · {{ __('Aircons: :units', ['units' => $customer->units_count]) }} · {{ __('Bookings: :jobs', ['jobs' => $customer->bookings_count]) }}
                    </span>
                </span>
                <x-icon name="chevron-right" class="shrink-0 text-slate-400" />
            </a>
        @empty
            <div class="card py-10 text-center">
                <x-icon name="search" class="mx-auto h-9 w-9 text-slate-400" />
                <p class="mt-2 font-medium text-slate-700">
                    {{ $search === '' ? __('No customers yet. Bookings and the import add them.') : __('No customer matches. Search by name, or by the whole mobile number.') }}
                </p>
            </div>
        @endforelse
    </div>

    <div class="mt-4">{{ $customers->links() }}</div>
@endsection
