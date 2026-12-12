@extends('layouts.public')

@section('title', $unit ? $unit->label() : __('Aircon sticker'))

@use('Carbon\CarbonImmutable')
@use('Carbon\CarbonInterface')

@push('head')
    {{-- The address holds the sticker's secret code: never send it on to other sites, never list it in search. --}}
    <meta name="referrer" content="no-referrer">
    <meta name="robots" content="noindex, nofollow">
@endpush

@section('content')
    @if ($unit)
        @php
            $last = $visits->first();
            // A day, not a moment: "today" or "5 months ago", never "4 hours ago".
            $ago = $last?->scheduled_date->isToday() ? 'today' : $last?->scheduled_date->diffForHumans(CarbonImmutable::today(), CarbonInterface::DIFF_RELATIVE_TO_NOW);
        @endphp

        {{-- Only the unit and its record: no name, number or address (anyone near the aircon can scan this). --}}
        <article class="card p-5" aria-labelledby="unit-heading">
            <div class="flex items-center gap-3">
                <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-cool-50 text-cool-600" aria-hidden="true">
                    <x-icon name="aircon" class="h-7 w-7" />
                </span>
                <div class="min-w-0">
                    <p class="text-sm text-slate-600">{{ __('Aircon') }}</p>
                    <h1 id="unit-heading" class="text-2xl leading-tight font-semibold break-words">{{ $unit->label() }}</h1>
                </div>
            </div>

            <dl class="mt-4 space-y-4 border-t border-line pt-4">
                <div>
                    <dt class="text-sm text-slate-600">{{ __('Last service') }}</dt>
                    @if ($last)
                        <dd class="font-semibold">{{ $last->services->pluck('type_name')->join(' + ') }}</dd>
                        <dd class="text-sm text-slate-600">{{ $last->scheduled_date->translatedFormat('M j, Y') }} · {{ $ago }}</dd>
                    @else
                        <dd class="font-semibold">{{ __('None recorded yet') }}</dd>
                    @endif
                </div>

                <div>
                    <dt class="text-sm text-slate-600">{{ __('Warranty') }}</dt>
                    @forelse ($warranties as $warranty)
                        <dd class="flex flex-wrap items-baseline gap-x-2">
                            <span class="font-semibold">{{ $warranty->warranty_type->label() }}</span>
                            <span class="text-sm text-slate-600">{{ __('until :day', ['day' => $warranty->end_date->translatedFormat('M j, Y')]) }}</span>
                        </dd>
                    @empty
                        <dd class="font-semibold">{{ __('None running now') }}</dd>
                    @endforelse
                </div>

                @if ($visits->count() > 1)
                    <div>
                        <dt class="text-sm text-slate-600">{{ __('Earlier visits') }}</dt>
                        @foreach ($visits->skip(1) as $visit)
                            <dd>{{ $visit->scheduled_date->translatedFormat('M j, Y') }} · {{ $visit->services->pluck('type_name')->join(' + ') }}</dd>
                        @endforeach
                    </div>
                @endif
            </dl>
        </article>

        <section class="mt-6" aria-labelledby="book-heading">
            <h2 id="book-heading" class="text-xl font-semibold">{{ __('Book this aircon again') }}</h2>
            @if ($services->isEmpty())
                <p class="mt-2">{{ __('Online booking is closed right now. Please call the shop.') }}</p>
            @else
                <form method="POST" action="{{ route('stickers.book', $sticker->code) }}" class="mt-3 grid gap-2">
                    @csrf
                    @foreach ($services as $service)
                        <button type="submit" name="service" value="{{ $service->service_type_id }}"
                                @class(['btn btn-lg w-full justify-between', 'btn-primary' => $loop->first, 'btn-secondary' => ! $loop->first])>
                            <span class="flex min-w-0 items-center gap-2"><x-icon :name="$service->icon()" /> {{ $service->type_name }}</span>
                            <x-icon name="arrow-right" />
                        </button>
                    @endforeach
                </form>
                <p class="mt-3 text-sm text-slate-600">
                    {{ __('Book with the same mobile number as last time, so the shop knows it is this aircon. This page never shows your name, number or address.') }}
                </p>
            @endif
        </section>
    @else
        {{-- A printed sticker that no technician has put on a unit yet. --}}
        <div class="card p-6 text-center">
            <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-2xl bg-cool-50 text-cool-600" aria-hidden="true">
                <x-icon name="aircon" class="h-8 w-8" />
            </span>
            <h1 class="mt-3 text-xl font-semibold">{{ __('This sticker is not on an aircon yet') }}</h1>
            <p class="mt-1 text-slate-600">{{ __('Our technician links it after a job. You can still book a service.') }}</p>
            <a href="{{ route('booking.create') }}" class="btn btn-primary btn-lg mt-5 w-full">{{ __('Book a service') }} <x-icon name="arrow-right" /></a>
        </div>
    @endif
@endsection
