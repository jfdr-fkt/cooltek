@extends('layouts.public')

@section('title', 'Aircon cleaning, repair and installation in Tagum City')

@php
    $phone = config('cooltek.business.phone');
    $years = now()->year - config('cooltek.business.established');
    $samples = [
        ['work-filter', 'Dirty filter next to a cleaned filter'],
        ['work-outdoor', 'Outdoor units mounted on a wall'],
        ['work-van', 'Our service vehicle'],
        ['work-tools', 'Tools we bring to every job'],
    ];
@endphp

@section('hero')
    <section class="relative isolate overflow-hidden bg-brand-900 text-white" aria-labelledby="hero-title">
        <x-media :item="$hero" placeholder="hero" alt="" background eager sizes="100vw"
                 class="absolute inset-0 -z-10 h-full w-full object-cover" />
        <div class="absolute inset-0 -z-10 bg-linear-to-t from-brand-900 via-brand-900/60 to-brand-900/10" aria-hidden="true"></div>

        <div class="mx-auto flex min-h-[30rem] max-w-xl flex-col justify-end px-4 pt-40 pb-8 sm:min-h-[36rem]">
            <p class="badge w-fit bg-white/15 text-sm text-white backdrop-blur">
                <x-icon name="map-pin" class="h-4 w-4" /> Tagum City and nearby towns
            </p>
            <h1 id="hero-title" class="mt-3 text-4xl leading-tight font-extrabold">Cool, clean aircon.<br>Done right.</h1>
            <p class="mt-2 text-lg text-brand-100">Cleaning, repair and installation by {{ config('cooltek.business.short_name') }}.</p>

            <div class="mt-5 grid grid-cols-5 gap-2">
                <a href="{{ route('booking.create') }}" class="btn btn-lg col-span-3 bg-white text-brand-800 hover:bg-brand-50">
                    <x-icon name="calendar" /> Book now
                </a>
                @if ($phone)
                    <a href="tel:{{ preg_replace('/\D/', '', $phone) }}" class="btn btn-lg col-span-2 bg-white/15 text-white ring-2 ring-white/60 ring-inset backdrop-blur hover:bg-white/25">
                        <x-icon name="phone" /> Call
                    </a>
                @endif
            </div>

            @if ($hero?->isVideo())
                <button type="button" class="mt-4 inline-flex w-fit items-center gap-2 rounded-full bg-black/30 px-3 py-1.5 text-sm font-bold backdrop-blur" data-video-toggle hidden>
                    <span data-video-toggle-label>Pause video</span>
                </button>
            @endif
        </div>
    </section>

    {{-- Why us --}}
    <div class="bg-white shadow-sm">
        <ul class="mx-auto grid max-w-xl grid-cols-3 divide-x divide-slate-200 px-2 py-4 text-center">
            <li class="px-2">
                <span class="block text-2xl font-extrabold text-brand-800">{{ $years }}+ yrs</span>
                <span class="text-sm font-semibold text-slate-600">in Tagum</span>
            </li>
            <li class="px-2">
                <span class="block text-2xl font-extrabold text-brand-800">{{ config('cooltek.warranty.shop_months') }} mo</span>
                <span class="text-sm font-semibold text-slate-600">service warranty</span>
            </li>
            <li class="px-2">
                <span class="block text-2xl font-extrabold text-brand-800">₱0</span>
                <span class="text-sm font-semibold text-slate-600">to book online</span>
            </li>
        </ul>
    </div>
@endsection

@section('content')
    {{-- Services --}}
    <section aria-labelledby="services-title">
        <h2 id="services-title" class="text-2xl font-extrabold">Our services</h2>
        <div class="mt-3 space-y-4">
            @foreach ($services as $service)
                <article class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                    <x-media :item="$service->photo" :placeholder="$service->placeholder()" :alt="$service->type_name"
                             class="aspect-[4/3] w-full object-cover" />
                    <div class="p-4">
                        <h3 class="flex items-center gap-2 text-xl font-extrabold">
                            <span class="tile-icon h-10 w-10"><x-icon :name="$service->icon()" /></span>
                            {{ $service->type_name }}
                        </h3>
                        @if ($service->description)
                            <p class="mt-2 text-slate-700">{{ $service->description }}</p>
                        @endif
                        <a href="{{ route('booking.create', ['service' => $service->service_type_id]) }}" class="btn btn-primary mt-4 w-full">
                            Book {{ strtolower(strtok($service->type_name, ' /')) }} <x-icon name="arrow-right" />
                        </a>
                    </div>
                </article>
            @endforeach
        </div>
    </section>

    {{-- How it works --}}
    <section class="mt-10" aria-labelledby="how-title">
        <h2 id="how-title" class="text-2xl font-extrabold">How it works</h2>
        <ol class="mt-3 space-y-3">
            @foreach ([
                ['calendar', 'Pick a service and a day', 'Takes about a minute. No account.'],
                ['phone', 'We confirm by call or text', 'We set the exact time with you.'],
                ['check', 'We do the job, you pay after', 'Cash or GCash. Warranty starts that day.'],
            ] as $i => [$icon, $title, $text])
                <li class="card flex items-center gap-4">
                    <span class="relative flex h-12 w-12 shrink-0 items-center justify-center rounded-full bg-brand-700 text-white">
                        <x-icon :name="$icon" />
                        <span class="absolute -top-1 -right-1 flex h-6 w-6 items-center justify-center rounded-full bg-cool-500 text-xs font-extrabold">{{ $i + 1 }}</span>
                    </span>
                    <span>
                        <span class="block font-bold">{{ $title }}</span>
                        <span class="block text-slate-600">{{ $text }}</span>
                    </span>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- Our work --}}
    <section class="mt-10" aria-labelledby="work-title">
        <h2 id="work-title" class="text-2xl font-extrabold">Our work</h2>
        <ul class="mt-3 grid grid-cols-2 gap-3">
            @forelse ($gallery as $item)
                <li @class(['overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200', 'col-span-2' => $item->isVideo()])>
                    @if ($item->isVideo())
                        <x-media :item="$item" placeholder="hero" class="aspect-video w-full bg-black object-contain" />
                    @else
                        <a href="{{ $item->url() }}" data-lightbox class="block">
                            <x-media :item="$item" placeholder="hero" sizes="(min-width: 640px) 288px, 50vw" class="aspect-square w-full object-cover" />
                        </a>
                    @endif
                    <p class="p-2.5 text-sm font-semibold text-slate-700">{{ $item->alt_text }}</p>
                </li>
            @empty
                @foreach ($samples as [$file, $caption])
                    <li class="overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-200">
                        <x-media placeholder="{{ $file }}" :alt="$caption" class="aspect-square w-full object-cover" />
                        <p class="p-2.5 text-sm font-semibold text-slate-700">{{ $caption }}</p>
                    </li>
                @endforeach
            @endforelse
        </ul>
    </section>

    {{-- Where --}}
    <section class="mt-10" aria-labelledby="where-title">
        <h2 id="where-title" class="text-2xl font-extrabold">Where we work</h2>
        <ul class="mt-3 flex flex-wrap gap-2">
            @foreach ($towns as $town)
                <li class="badge bg-white px-3 py-2 text-base text-slate-800 ring-1 ring-slate-200"><x-icon name="map-pin" class="h-4 w-4 text-cool-600" /> {{ $town }}</li>
            @endforeach
        </ul>
        <p class="mt-3 font-semibold text-slate-700">Installation: any location.</p>
    </section>

    {{-- Final call to action --}}
    <section class="mt-10 rounded-3xl bg-brand-800 p-6 text-center text-white" aria-labelledby="cta-title">
        <h2 id="cta-title" class="text-2xl font-extrabold">Is your aircon not cooling?</h2>
        <p class="mt-1 text-brand-100">Book now and we'll call you to confirm.</p>
        <a href="{{ route('booking.create') }}" class="btn btn-lg mt-5 w-full bg-white text-brand-800 hover:bg-brand-50">
            <x-icon name="calendar" /> Book a service
        </a>
        <a href="{{ route('track.create') }}" class="btn mt-2 w-full text-white underline">Already booked? Track it</a>
    </section>

    {{-- Bigger view of a gallery photo --}}
    <dialog id="lightbox" class="m-auto max-h-[90vh] max-w-[95vw] overflow-visible bg-transparent p-0 backdrop:bg-black/80">
        <img src="" alt="" class="max-h-[85vh] max-w-[95vw] rounded-xl object-contain">
        <form method="dialog" class="mt-3 text-center">
            <button class="btn btn-sm bg-white text-slate-900"><x-icon name="x" class="h-5 w-5" /> Close</button>
        </form>
    </dialog>
@endsection
