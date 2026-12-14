@extends('layouts.public')

@section('title', __('Aircon cleaning, repair and installation in Tagum City'))
@section('wide', true)

@php
    $phone = config('cooltek.business.phone');
    $years = now()->year - config('cooltek.business.established');
    $samples = [
        ['work-filter', __('Dirty filter next to a cleaned filter')],
        ['work-outdoor', __('Outdoor units mounted on a wall')],
        ['work-van', __('Our service vehicle')],
        ['work-tools', __('Tools we bring to every job')],
    ];
@endphp

@section('hero')
    <section class="page-part bg-linear-to-b from-cool-50 to-white" aria-labelledby="hero-title">
        <div class="mx-auto max-w-xl px-4 pt-8 lg:grid lg:max-w-6xl lg:grid-cols-[1.05fr_1fr] lg:items-center lg:gap-14 lg:px-6 lg:pt-16 lg:pb-16">
            <div>
            <p class="rise text-[0.9375rem] font-medium text-brand-700">{{ __('Tagum City and nearby towns') }}</p>
            <h1 id="hero-title" class="rise mt-2 text-[2.375rem] leading-[1.08] font-semibold [animation-delay:40ms] lg:text-[3.75rem] lg:leading-[1.02] lg:tracking-tight">
                {{ __('Cool, clean aircon.') }} <span class="text-brand-600">{{ __('Done right.') }}</span>
            </h1>
            <p class="rise mt-3 text-lg text-slate-600 [animation-delay:80ms]">
                {{ __('Cleaning, repair and installation by :shop. You pay after the job.', ['shop' => config('cooltek.business.short_name')]) }}
            </p>

            <div class="rise mt-6 grid gap-2.5 [animation-delay:120ms] lg:flex lg:flex-wrap lg:gap-3">
                <a href="{{ route('booking.create') }}" class="btn btn-primary btn-lg">
                    {{ __('Book a service') }} <x-icon name="arrow-right" />
                </a>
                @if ($phone)
                    <a href="tel:{{ preg_replace('/\D/', '', $phone) }}" class="btn btn-secondary btn-lg">
                        <x-icon name="phone" /> {{ __('Call :phone', ['phone' => $phone]) }}
                    </a>
                @endif
            </div>
            <p class="rise mt-4 text-center [animation-delay:140ms] lg:text-left">
                <a href="{{ route('track.create') }}" class="link">{{ __('Already booked? Track it') }}</a>
            </p>

            </div>

            <div class="relative lg:row-span-2">
            <div class="rise relative mt-7 overflow-hidden rounded-3xl bg-slate-100 [animation-delay:160ms] lg:mt-0 lg:shadow-float">
                <x-media :item="$hero" placeholder="hero" alt="" background eager sizes="(min-width: 1024px) 540px, (min-width: 640px) 578px, calc(100vw - 2rem)"
                         class="aspect-[4/3] w-full object-cover" />
                @if ($hero?->isVideo())
                    <button type="button" class="absolute bottom-3 left-3 inline-flex min-h-9 items-center gap-2 rounded-full bg-black/55 px-3 text-sm font-medium text-[#fff]" data-video-toggle hidden>
                        <span data-video-toggle-label>{{ __('Pause video') }}</span>
                    </button>
                @endif
            </div>
            {{-- Computers: real availability, from the same day levels as the booking page. --}}
            @if ($nextOpenDay)
                <a href="{{ route('booking.create') }}" class="rise floating-card -bottom-6 -left-6 hidden [animation-delay:260ms] lg:flex">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-emerald-50 text-emerald-700" aria-hidden="true"><x-icon name="calendar" class="h-5 w-5" /></span>
                    <span>
                        <span class="block text-sm text-slate-600">{{ __('Next open day') }}</span>
                        <span class="block font-semibold">{{ $nextOpenDay->isTomorrow() ? 'Tomorrow, '.$nextOpenDay->translatedFormat('M j') : $nextOpenDay->translatedFormat('l, M j') }}</span>
                    </span>
                </a>
            @endif
            <div class="rise floating-card -top-5 -right-4 hidden [animation-delay:320ms] lg:flex" aria-hidden="true">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-700"><x-icon name="cash" class="h-5 w-5" /></span>
                <span>
                    <span class="block text-sm text-slate-600">{{ __('Cash or GCash') }}</span>
                    <span class="block font-semibold">{{ __('Pay after the job') }}</span>
                </span>
            </div>
            </div>

            {{-- Why us --}}
            <ul class="rise mt-6 grid grid-cols-3 divide-x divide-line text-center [animation-delay:180ms] lg:mt-10 lg:max-w-md lg:text-left lg:[&>li]:px-0 lg:[&>li+li]:pl-6">
                <li class="px-2">
                    <span class="block text-lg font-semibold min-[360px]:text-xl">{{ __(':count+ years', ['count' => $years]) }}</span>
                    <span class="block text-sm text-slate-600">{{ __('in Tagum') }}</span>
                </li>
                <li class="px-2">
                    <span class="block text-lg font-semibold min-[360px]:text-xl">{{ __(':count months', ['count' => config('cooltek.warranty.shop_months')]) }}</span>
                    <span class="block text-sm text-slate-600">{{ __('warranty') }}</span>
                </li>
                <li class="px-2">
                    <span class="block text-lg font-semibold min-[360px]:text-xl">{{ __('Free') }}</span>
                    <span class="block text-sm text-slate-600">{{ __('to book') }}</span>
                </li>
            </ul>
        </div>
    </section>
@endsection

@section('content')
    {{-- Services: the whole row opens the booking form with that service picked --}}
    <section class="mt-4 lg:mt-8" aria-labelledby="services-title">
        <h2 id="services-title" class="reveal text-2xl font-semibold lg:text-3xl">{{ __('Our services') }}</h2>
        <ul class="mt-3 divide-y divide-line border-y border-line lg:mt-6 lg:grid lg:grid-cols-3 lg:gap-6 lg:divide-y-0 lg:border-0">
            @foreach ($services as $service)
                <li class="reveal">
                    <a href="{{ route('booking.create', ['service' => $service->service_type_id]) }}" class="group flex items-center gap-4 py-4 lg:h-full lg:flex-col lg:items-stretch lg:rounded-3xl lg:border lg:border-line lg:bg-white lg:p-3 lg:pb-5 lg:transition lg:duration-200 lg:hover:-translate-y-0.5 lg:hover:shadow-float">
                        <x-media :item="$service->photo" :placeholder="$service->placeholder()" alt="" sizes="(min-width: 1024px) 360px, 96px"
                                 class="h-22 w-22 shrink-0 rounded-2xl bg-slate-100 object-cover lg:aspect-[4/3] lg:h-auto lg:w-full" />
                        <span class="min-w-0 flex-1 lg:px-2">
                            <span class="block text-lg leading-snug font-semibold">{{ __($service->type_name) }}</span>
                            @if ($service->description)
                                <span class="mt-0.5 block text-slate-600">{{ __($service->description) }}</span>
                            @endif
                            <span class="mt-1.5 inline-flex items-center gap-1 font-medium text-brand-700">
                                {{ __('Book :service', ['service' => mb_strtolower(strtok(__($service->type_name), ' /'))]) }}
                                <x-icon name="arrow-right" class="h-4 w-4 transition-transform duration-200 group-hover:translate-x-1" />
                            </span>
                        </span>
                    </a>
                </li>
            @endforeach
        </ul>
        <p class="reveal mt-4 lg:mt-6">
            <a href="{{ route('booking.create') }}#not-sure" class="link inline-flex items-center gap-1.5 font-medium">
                <x-icon name="help" class="h-5 w-5 shrink-0" /> {{ __('Not sure which one? Answer two quick questions.') }}
            </a>
        </p>
    </section>

    {{-- Our work, right after the services: the newest piece large (new uploads go to the top), the rest in a grid. --}}
    <section class="mt-12 lg:mt-20" aria-labelledby="work-title">
        <h2 id="work-title" class="reveal text-2xl font-semibold lg:text-3xl">{{ __('Our work') }}</h2>
        @if ($gallery->isEmpty())
            <ul class="mt-4 grid grid-cols-2 gap-x-3 gap-y-5 lg:mt-6 lg:grid-cols-4 lg:gap-x-5">
                @foreach ($samples as [$file, $caption])
                    <li class="reveal">
                        <x-media placeholder="{{ $file }}" :alt="$caption" class="aspect-square w-full rounded-2xl bg-slate-100 object-cover" />
                        <p class="mt-2 text-sm text-slate-600">{{ $caption }}</p>
                    </li>
                @endforeach
            </ul>
        @else
            {{-- No captions here, they fill a phone screen: a photo's description shows when it is opened (lightbox). --}}
            @php($featured = $gallery->first())
            <div class="reveal relative mt-4 overflow-hidden rounded-3xl bg-slate-100 lg:mt-6">
                @if ($featured->isVideo())
                    <x-media :item="$featured" placeholder="hero" class="aspect-video w-full bg-black object-contain" />
                @else
                    <a href="{{ $featured->url() }}" data-lightbox data-caption="{{ $featured->alt_text }}" class="group block">
                        <x-media :item="$featured" placeholder="hero" sizes="(min-width: 1024px) 1104px, calc(100vw - 2rem)"
                                 class="aspect-[4/3] w-full object-cover transition-transform duration-500 ease-soft group-hover:scale-[1.02] lg:aspect-[16/9]" />
                    </a>
                @endif
                @if ($featured->isNew())
                    <span class="badge pointer-events-none absolute top-3 left-3 bg-white text-brand-700 shadow-float">{{ __('New') }}</span>
                @endif
            </div>

            {{-- Four more, then the rest behind a button so a full gallery doesn't take over the page. Folded photos load only when opened. --}}
            @if ($gallery->count() > 1)
                @php($shownFirst = 4)
                <ul class="mt-3 grid grid-cols-2 gap-3 lg:mt-5 lg:grid-cols-4 lg:gap-5">
                    @foreach ($gallery->slice(1) as $item)
                        @if ($loop->iteration === $shownFirst + 1)
                            </ul>
                            <details class="group mt-3 lg:mt-5">
                                <summary class="btn btn-secondary w-full cursor-pointer list-none sm:w-auto [&::-webkit-details-marker]:hidden">
                                    <span class="group-open:hidden">{{ __('Show :count more', ['count' => $loop->remaining + 1]) }}</span>
                                    <span class="hidden group-open:inline">{{ __('Hide') }}</span>
                                    <x-icon name="chevron-right" class="rotate-90 transition-transform group-open:-rotate-90" />
                                </summary>
                                <ul class="mt-3 grid grid-cols-2 gap-3 lg:mt-5 lg:grid-cols-4 lg:gap-5">
                        @endif
                        <li @class(['reveal', 'col-span-2' => $item->isVideo()])>
                            <div class="relative">
                                @if ($item->isVideo())
                                    <x-media :item="$item" placeholder="hero" class="aspect-video w-full rounded-2xl bg-black object-contain" />
                                @else
                                    <a href="{{ $item->url() }}" data-lightbox data-caption="{{ $item->alt_text }}" class="group block overflow-hidden rounded-2xl bg-slate-100">
                                        <x-media :item="$item" placeholder="hero" sizes="(min-width: 640px) 288px, 50vw"
                                                 class="aspect-square w-full object-cover transition-transform duration-500 ease-soft group-hover:scale-[1.03]" />
                                    </a>
                                @endif
                                @if ($item->isNew())
                                    <span class="badge pointer-events-none absolute top-2 left-2 bg-white text-brand-700 shadow-float">{{ __('New') }}</span>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($gallery->count() > $shownFirst + 1)
                    </details>
                @endif
            @endif
        @endif
    </section>

    {{-- How it works --}}
    <section class="mt-12 lg:mt-20" aria-labelledby="how-title">
        <h2 id="how-title" class="reveal text-2xl font-semibold lg:text-3xl">{{ __('How it works') }}</h2>
        <ol class="mt-5 space-y-5 lg:mt-8 lg:grid lg:grid-cols-3 lg:gap-6 lg:space-y-0">
            @foreach ([
                [__('Pick a service and a day'), __('Takes about a minute. No account.')],
                [__('We confirm by call or text'), __('We set the exact time with you.')],
                [__('We do the job, you pay after'), __('Cash or GCash. Warranty starts that day.')],
            ] as $i => [$title, $text])
                <li class="reveal flex gap-4 lg:rounded-3xl lg:bg-slate-50 lg:p-6">
                    <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-brand-50 font-semibold text-brand-700 lg:bg-white lg:ring-1 lg:ring-line" aria-hidden="true">{{ $i + 1 }}</span>
                    <span class="pt-1">
                        <span class="block font-semibold">{{ $title }}</span>
                        <span class="block text-slate-600">{{ $text }}</span>
                    </span>
                </li>
            @endforeach
        </ol>
    </section>

    {{-- Where --}}
    <div class="lg:mt-20 lg:grid lg:grid-cols-2 lg:items-center lg:gap-10">
    <section class="reveal mt-12 lg:mt-0" aria-labelledby="where-title">
        <h2 id="where-title" class="text-2xl font-semibold lg:text-3xl">{{ __('Where we work') }}</h2>
        <p class="mt-2 text-lg">{{ collect($towns)->join(', ', ' '.__('and').' ') }}.</p>
        <p class="mt-1 text-slate-600">{{ __('Installation: any location.') }}</p>
    </section>

    {{-- Final call to action --}}
    <section class="reveal mt-12 rounded-3xl bg-brand-50 p-6 text-center lg:mt-0 lg:p-10" aria-labelledby="cta-title">
        <h2 id="cta-title" class="text-2xl font-semibold">{{ __('Is your aircon not cooling?') }}</h2>
        <p class="mt-1 text-slate-700">{{ __('Book now and we\'ll call you to confirm.') }}</p>
        <a href="{{ route('booking.create') }}" class="btn btn-primary btn-lg mt-5 w-full lg:w-auto lg:px-8">
            {{ __('Book a service') }} <x-icon name="arrow-right" />
        </a>
    </section>
    </div>

    {{-- Bigger view of a gallery photo --}}
    <dialog id="lightbox" class="m-auto max-h-[90vh] max-w-[95vw] overflow-visible bg-transparent p-0 backdrop:bg-black/80">
        <img src="" alt="" class="max-h-[80vh] max-w-[95vw] rounded-2xl object-contain">
        {{-- What the uploader wrote about the photo (data-caption); nothing when they wrote nothing. Screen readers already get it from the alt text. --}}
        <p class="mx-auto mt-3 max-w-prose text-center text-white" aria-hidden="true" data-lightbox-caption hidden></p>
        <form method="dialog" class="mt-3 text-center">
            <button class="btn btn-sm bg-white text-ink"><x-icon name="x" class="h-5 w-5" /> {{ __('Close') }}</button>
        </form>
    </dialog>
@endsection
