@extends('layouts.staff')

@section('title', __('Photos & videos'))

@use('App\Enums\MediaPlacement')
@use('App\Http\Requests\Admin\StoreMediaRequest')
@use('Illuminate\Support\Facades\Vite')

@php
    $acceptAll = implode(',', [...StoreMediaRequest::IMAGE_TYPES, ...StoreMediaRequest::VIDEO_TYPES]);
    $acceptImages = implode(',', StoreMediaRequest::IMAGE_TYPES);
    $fileInput = 'block w-full rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 p-2 text-sm text-slate-700 file:mr-3 file:min-h-11 file:rounded-lg file:border-0 file:bg-brand-700 file:px-4 file:font-semibold file:text-white';
    $galleryLeft = max(0, config('cooltek.media.max_gallery_items') - $gallery->count());
    $limits = [
        'imageMb' => config('cooltek.media.max_image_kb') / 1024,
        'videoMb' => config('cooltek.media.max_video_kb') / 1024,
    ];
    // Words media-upload.js writes, in this page's language (the JSON at the end of the page).
    $uploadText = [
        'photo' => __('Photo'),
        'video' => __('Video'),
        'waiting' => __('Waiting…'),
        'uploading' => __('Uploading… :percent%'),
        'added' => __('Added'),
        'notSupported' => __('Use a JPG, PNG or WebP photo, or an MP4 video.'),
        'photosOnly' => __('Service cards use a photo. Add videos to "Our work" or the top banner.'),
        'tooBigPhoto' => __('Photos can be up to :size MB.', ['size' => $limits['imageMb']]),
        'tooBigVideo' => __('Videos can be up to :size MB. Try a shorter clip.', ['size' => $limits['videoMb']]),
        'tooMany' => __('Only :count more fit in the gallery. Delete old ones to add more.'),
        'failed' => __('The upload failed. Check the connection and try again.'),
        'expired' => __('This page was open for a long time, so it expired. Nothing was sent. Reload the page and pick again.'),
        'allAdded' => __('All added. Showing them now…'),
        'someFailed' => __(':done of :total added. The ones marked in red were not added.'),
        'maxImageKb' => config('cooltek.media.max_image_kb'),
        'maxVideoKb' => config('cooltek.media.max_video_kb'),
    ];
@endphp

@section('content')
    <x-back :href="route('menu')" :label="__('More')" class="lg:hidden" />

    <div class="flex items-center justify-between gap-3">
        <h1 class="text-2xl font-semibold">{{ __('Photos & videos') }}</h1>
        <a href="{{ route('home') }}" target="_blank" rel="noopener" class="btn btn-soft btn-sm">{{ __('View site') }}<span class="sr-only"> {{ __('(opens in a new tab)') }}</span></a>
    </div>

    <div class="mt-4">
        <x-error-summary />
    </div>

    {{--
        Every upload form below works on its own (one file, posted with the page by its Upload button).
        With JavaScript, resources/js/media-upload.js takes over: a file goes up as soon as it is picked
        (several at once in "Our work"), one request per file, and the Upload button is hidden.
        The description comes first, so it can be written before picking.
    --}}

    {{-- 1. Our work: what is added most often, so it comes first. New items go to the top of the home page. --}}
    <section id="gallery" class="scroll-mt-20" aria-labelledby="gallery-heading">
        <h2 id="gallery-heading" class="section-title">{{ __('Our work · :count of :max', ['count' => $gallery->count(), 'max' => config('cooltek.media.max_gallery_items')]) }}</h2>

        <form method="POST" action="{{ route('admin.media.store') }}" enctype="multipart/form-data" class="card space-y-3"
              data-media-upload data-multiple data-left="{{ $galleryLeft }}">
            @csrf
            <input type="hidden" name="placement" value="{{ MediaPlacement::Gallery->value }}">
            <p class="text-slate-600">{{ __('New photos and videos go to the top of "Our work" on the home page. The newest shows large.') }}</p>
            <div>
                <label for="gallery-alt" class="label">{{ __('What does it show? (optional)') }}</label>
                <input type="text" id="gallery-alt" name="alt_text" class="input" maxlength="150" placeholder="{{ __('Before and after cleaning, Visayan Village') }}">
            </div>
            <div>
                <label for="gallery-file" class="label" data-label-js="{{ __('Add photos and videos') }}">{{ __('Add a photo or video') }}</label>
                <input type="file" id="gallery-file" name="file" accept="{{ $acceptAll }}" required class="{{ $fileInput }}" @disabled($galleryLeft === 0)>
                <p class="help" data-js-only hidden>{{ __('Pick one or several. Each one goes up as soon as you pick it.') }}</p>
            </div>
            <ul class="space-y-3" data-upload-queue hidden></ul>
            <p class="font-medium" role="status" aria-live="polite" data-upload-status></p>
            <button type="submit" class="btn btn-primary w-full" data-upload-button @disabled($galleryLeft === 0)><x-icon name="plus" /> <span data-upload-label>{{ __('Add to gallery') }}</span></button>
            @if ($galleryLeft === 0)
                <p class="help">{{ __('The gallery is full (:count items). Delete an old one first.', ['count' => config('cooltek.media.max_gallery_items')]) }}</p>
            @endif
        </form>

        @if ($gallery->isEmpty())
            <div class="card mt-3 py-8 text-center">
                <x-icon name="sparkles" class="mx-auto h-10 w-10 text-slate-400" />
                <p class="mt-2 font-semibold text-slate-700">{{ __('Sample pictures are showing on the site until you add your own.') }}</p>
            </div>
        @else
            {{-- The newest few stay open; the rest fold behind a button so the page stays short (it remembers being opened). --}}
            @php($shownFirst = 3)
            <ul class="stagger mt-3 space-y-3">
                @foreach ($gallery as $item)
                    @if ($loop->iteration === $shownFirst + 1)
                        </ul>
                        <details class="group mt-3" data-remember="admin-gallery">
                            <summary class="btn btn-secondary w-full cursor-pointer list-none [&::-webkit-details-marker]:hidden">
                                <span class="group-open:hidden">{{ __('Show :count more', ['count' => $loop->remaining + 1]) }}</span>
                                <span class="hidden group-open:inline">{{ __('Hide') }}</span>
                                <x-icon name="chevron-right" class="rotate-90 transition-transform group-open:-rotate-90" />
                            </summary>
                            <ul class="mt-3 space-y-3">
                    @endif
                    <li @class(['card', 'opacity-60' => ! $item->is_visible])>
                        <div class="flex gap-3">
                            <div class="w-28 shrink-0 self-start overflow-hidden rounded-xl bg-black">
                                @if ($item->isVideo())
                                    <video src="{{ $item->url() }}{{ $item->posterUrl() ? '' : '#t=0.1' }}" @if ($item->posterUrl()) poster="{{ $item->posterUrl() }}" @endif
                                           preload="metadata" muted playsinline class="aspect-square w-full object-cover" aria-label="{{ $item->description() }}"></video>
                                @else
                                    <img src="{{ $item->thumbUrl() }}" alt="{{ $item->description() }}" loading="lazy" class="aspect-square w-full object-cover">
                                @endif
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap gap-1">
                                    <span class="badge bg-slate-100 text-slate-700">{{ $item->kind->label() }}</span>
                                    @if ($loop->first)
                                        <span class="badge bg-brand-50 text-brand-800">{{ __('Shows large') }}</span>
                                    @endif
                                    @if ($item->clip_start || $item->clip_end)
                                        <span class="badge bg-slate-100 text-slate-700">{{ __('Plays :from to :to', ['from' => gmdate('i:s', (int) $item->clip_start), 'to' => $item->clip_end ? gmdate('i:s', (int) $item->clip_end) : __('end')]) }}</span>
                                    @endif
                                    @unless ($item->is_visible)
                                        <span class="badge bg-amber-100 text-amber-900">{{ __('Hidden') }}</span>
                                    @endunless
                                </div>
                                <div class="mt-2 flex flex-wrap gap-1">
                                    <form method="POST" action="{{ route('admin.media.move', $item) }}">
                                        @csrf
                                        <input type="hidden" name="direction" value="up">
                                        <button type="submit" class="icon-btn bg-slate-100" aria-label="{{ __('Move up') }}" @disabled($loop->first)><x-icon name="chevron-left" class="rotate-90" /></button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.media.move', $item) }}">
                                        @csrf
                                        <input type="hidden" name="direction" value="down">
                                        <button type="submit" class="icon-btn bg-slate-100" aria-label="{{ __('Move down') }}" @disabled($loop->last)><x-icon name="chevron-right" class="rotate-90" /></button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.media.destroy', $item) }}" class="ml-auto" data-hold="{{ __('Delete this :kind?', ['kind' => mb_strtolower($item->kind->label())]) }}">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm min-h-11 bg-rose-50 px-4 text-rose-700"><x-icon name="x" /> {{ __('Delete') }}</button>
                                    </form>
                                </div>
                            </div>
                        </div>

                        <form method="POST" action="{{ route('admin.media.update', $item) }}" class="mt-3 space-y-2">
                            @csrf
                            @method('PUT')
                            <label for="alt-{{ $item->media_id }}" class="sr-only">{{ __('Description') }}</label>
                            <input type="text" id="alt-{{ $item->media_id }}" name="alt_text" class="input" maxlength="150" value="{{ $item->alt_text }}">
                            <div class="flex items-center justify-between gap-3">
                                <span class="flex items-center gap-2">
                                    <input type="hidden" name="is_visible" value="0">
                                    <input type="checkbox" id="visible-{{ $item->media_id }}" name="is_visible" value="1" class="check mt-0" @checked($item->is_visible)>
                                    <label for="visible-{{ $item->media_id }}" class="font-semibold">{{ __('Show on site') }}</label>
                                </span>
                                <button type="submit" class="btn btn-secondary btn-sm">{{ __('Save') }}</button>
                            </div>
                        </form>
                    </li>
                @endforeach
            </ul>
            @if ($gallery->count() > $shownFirst)
                </details>
            @endif
        @endif
    </section>

    {{-- 2. Top banner --}}
    <section id="hero" class="card mt-6 scroll-mt-20" aria-labelledby="hero-heading">
        <h2 id="hero-heading" class="text-lg font-semibold">{{ __('Top banner') }}</h2>
        <p class="font-semibold text-slate-600">{{ __('The first thing customers see. Photo or video.') }}</p>

        <div class="relative mt-3 overflow-hidden rounded-xl bg-black">
            <x-media :item="$hero" placeholder="hero" :alt="__('Sample banner')" class="aspect-[4/3] w-full object-cover" />
            @unless ($hero)
                <span class="badge absolute top-2 left-2 bg-[#fbbf24] text-[#451a03]">{{ __('Sample picture') }}</span>
            @endunless
        </div>

        <form method="POST" action="{{ route('admin.media.store') }}" enctype="multipart/form-data" class="mt-4 space-y-3" data-media-upload>
            @csrf
            <input type="hidden" name="placement" value="{{ MediaPlacement::Hero->value }}">
            <div>
                <label for="hero-alt" class="label">{{ __('What does it show? (optional)') }}</label>
                <input type="text" id="hero-alt" name="alt_text" class="input" maxlength="150" placeholder="{{ __('Our team cleaning a split-type aircon') }}">
            </div>
            <div>
                <label for="hero-file" class="label">{{ $hero ? __('Replace with a photo or video') : __('Upload a photo or video') }}</label>
                <input type="file" id="hero-file" name="file" accept="{{ $acceptAll }}" required class="{{ $fileInput }}">
                <p class="help" data-js-only hidden>{{ __('It goes up as soon as you pick it.') }}</p>
            </div>
            <ul class="space-y-3" data-upload-queue hidden></ul>
            <p class="font-medium" role="status" aria-live="polite" data-upload-status></p>
            <button type="submit" class="btn btn-primary w-full" data-upload-button><x-icon name="plus" /> <span data-upload-label>{{ __('Upload') }}</span></button>
        </form>

        @if ($hero)
            <form method="POST" action="{{ route('admin.media.destroy', $hero) }}" class="mt-2" data-hold="{{ __('Remove the banner? The sample picture will show instead.') }}">
                @csrf
                @method('DELETE')
                <button type="submit" class="btn btn-danger btn-sm w-full">{{ __('Remove banner') }}</button>
            </form>
        @endif
    </section>

    {{-- 3. Service photos --}}
    <section id="service" class="mt-6 scroll-mt-20" aria-labelledby="service-heading">
        <h2 id="service-heading" class="section-title">{{ __('Service photos') }}</h2>
        <div class="space-y-4">
            @foreach ($services as $service)
                @php($photo = $servicePhotos->get($service->service_type_id))
                <div class="card">
                    <h3 class="flex items-center gap-2 font-semibold">
                        <span class="list-icon"><x-icon :name="$service->icon()" /></span> {{ $service->type_name }}
                    </h3>
                    <div class="relative mt-3 overflow-hidden rounded-xl">
                        <x-media :item="$photo" :placeholder="$service->placeholder()" :alt="__('Sample :service picture', ['service' => $service->type_name])" class="aspect-[4/3] w-full object-cover" />
                        @unless ($photo)
                            <span class="badge absolute top-2 left-2 bg-[#fbbf24] text-[#451a03]">{{ __('Sample picture') }}</span>
                        @endunless
                    </div>

                    <form method="POST" action="{{ route('admin.media.store') }}" enctype="multipart/form-data" class="mt-3 space-y-3" data-media-upload>
                        @csrf
                        <input type="hidden" name="placement" value="{{ MediaPlacement::Service->value }}">
                        <input type="hidden" name="service_type_id" value="{{ $service->service_type_id }}">
                        <div>
                            <label for="service-alt-{{ $service->service_type_id }}" class="label">{{ __('What does it show? (optional)') }}</label>
                            <input type="text" id="service-alt-{{ $service->service_type_id }}" name="alt_text" class="input" maxlength="150"
                                   value="{{ $photo?->alt_text }}" placeholder="{{ __(':service job in Tagum', ['service' => $service->type_name]) }}">
                        </div>
                        <div>
                            <label for="service-file-{{ $service->service_type_id }}" class="label">{{ $photo ? __('Replace photo') : __('Upload photo') }}</label>
                            <input type="file" id="service-file-{{ $service->service_type_id }}" name="file" accept="{{ $acceptImages }}" required class="{{ $fileInput }}">
                            <p class="help" data-js-only hidden>{{ __('It goes up as soon as you pick it.') }}</p>
                        </div>
                        <ul class="space-y-3" data-upload-queue hidden></ul>
                        <p class="font-medium" role="status" aria-live="polite" data-upload-status></p>
                        <button type="submit" class="btn btn-primary w-full" data-upload-button><x-icon name="plus" /> <span data-upload-label>{{ __('Upload') }}</span></button>
                    </form>

                    @if ($photo)
                        <form method="POST" action="{{ route('admin.media.destroy', $photo) }}" class="mt-2" data-hold="{{ __('Remove this photo?') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-sm w-full">{{ __('Remove photo') }}</button>
                        </form>
                    @endif
                </div>
            @endforeach
        </div>
    </section>

    {{-- One picked file going up (filled in by media-upload.js). Remove shows only when it did not go up. --}}
    <template id="upload-item">
        <li class="relative rounded-xl border border-line bg-white p-3">
            <button type="button" class="icon-btn absolute top-2 right-2 bg-rose-50 text-rose-700" data-remove hidden aria-label="{{ __('Remove from the list') }}"><x-icon name="x" /></button>
            <div class="flex gap-3 pr-12">
                <div class="relative h-20 w-20 shrink-0 overflow-hidden rounded-lg bg-slate-200">
                    <img alt="" class="h-full w-full object-cover" decoding="async" data-thumb hidden>
                    <span class="absolute inset-0 flex items-center justify-center text-slate-600" data-video-icon hidden><x-icon name="play" class="h-7 w-7" /></span>
                </div>
                <div class="min-w-0 flex-1">
                    <span class="badge bg-slate-100 text-slate-700" data-kind></span>
                    <p class="mt-1.5 text-sm font-medium text-slate-600" data-state></p>
                    <div class="progress mt-2" data-progress hidden><span class="w-0"></span></div>
                </div>
            </div>
            <p class="field-error" data-error hidden></p>
        </li>
    </template>

    {{-- Words media-upload.js writes, in this page's language. Data only: never run as a script. --}}
    <script type="application/json" id="media-upload-text" nonce="{{ Vite::cspNonce() }}">@json($uploadText)</script>
@endsection
