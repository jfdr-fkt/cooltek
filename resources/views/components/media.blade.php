@props([
    'item' => null,          // App\Models\MediaItem or null
    'placeholder',           // file name in public/images/placeholders (without .svg)
    'alt' => '',             // description used for the placeholder
    'eager' => false,        // true for the first picture on the page (loads first)
    'sizes' => '(min-width: 640px) 576px, 100vw',
    'background' => false,   // true for the top banner: video plays muted in a loop
])

{{--
    One photo or video. Uploaded photos come in two sizes (phones download the small one);
    pictures further down the page load only when scrolled to. Width and height are set
    so the page does not jump while loading.
--}}
@if ($item && $item->isVideo())
    {{-- A trimmed video keeps its whole file; app.js plays only the chosen part (data-clip-start/end). --}}
    @php($clip = ['data-clip-start' => $item->clip_start, 'data-clip-end' => $item->clip_end])
    @if ($background)
        <video {{ $attributes->merge($clip) }} src="{{ $item->url() }}" @if ($item->posterUrl()) poster="{{ $item->posterUrl() }}" @endif
               autoplay muted loop playsinline preload="metadata" aria-label="{{ $item->description() }}" data-background-video></video>
    @else
        <video {{ $attributes->merge($clip) }} src="{{ $item->url() }}{{ $item->posterUrl() ? '' : '#t='.($item->clip_start ?: 0.1) }}"
               @if ($item->posterUrl()) poster="{{ $item->posterUrl() }}" @endif
               controls playsinline preload="metadata" aria-label="{{ $item->description() }}"></video>
    @endif
@elseif ($item)
    <img {{ $attributes }} src="{{ $item->url() }}" @if ($item->srcset()) srcset="{{ $item->srcset() }}" sizes="{{ $sizes }}" @endif
         alt="{{ $item->description() }}" width="{{ $item->width }}" height="{{ $item->height }}"
         @if ($eager) fetchpriority="high" @else loading="lazy" @endif decoding="async">
@else
    <img {{ $attributes }} src="{{ asset('images/placeholders/'.$placeholder.'.svg') }}" alt="{{ $alt }}"
         width="{{ $placeholder === 'hero' ? 1600 : 800 }}" height="{{ $placeholder === 'hero' ? 900 : 600 }}"
         @if ($eager) fetchpriority="high" @else loading="lazy" @endif decoding="async">
@endif
