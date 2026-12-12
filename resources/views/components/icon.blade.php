@props(['name'])

{{-- Original line icons drawn for Cooltek (no icon font, CDN or licence). Decorative: the text next to each icon carries the meaning. --}}
<svg {{ $attributes->class(['h-6 w-6 shrink-0']) }} viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('home')
            <path d="M3 11l9-7 9 7"/><path d="M5 10v10h14V10"/><path d="M10 20v-5h4v5"/>
            @break
        @case('inbox')
            <path d="M3 13l3-8h12l3 8"/><path d="M3 13v6a1 1 0 001 1h16a1 1 0 001-1v-6"/><path d="M3 13h5l1.5 3h5l1.5-3h5"/>
            @break
        @case('calendar')
            <rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>
            @break
        @case('clipboard')
            <rect x="5" y="4" width="14" height="17" rx="2"/><path d="M9 4V3h6v1M9 10h6M9 14h6M9 18h3"/>
            @break
        @case('menu')
            <path d="M4 6h16M4 12h16M4 18h16"/>
            @break
        @case('language')
            <circle cx="12" cy="12" r="9"/><path d="M3 12h18M12 3c2.5 2.5 3.5 5.5 3.5 9s-1 6.5-3.5 9M12 3C9.5 5.5 8.5 8.5 8.5 12s1 6.5 3.5 9"/>
            @break
        @case('search')
            <circle cx="11" cy="11" r="7"/><path d="M20 20l-4-4"/>
            @break
        @case('phone')
            <path d="M5 4h4l2 5-2.5 1.5a11 11 0 005 5L15 13l5 2v4a2 2 0 01-2 2A16 16 0 013 6a2 2 0 012-2z"/>
            @break
        @case('message')
            <path d="M4 5h16v11H9l-5 4z"/>
            @break
        @case('plus')
            <path d="M12 5v14M5 12h14"/>
            @break
        @case('minus')
            <path d="M5 12h14"/>
            @break
        @case('check')
            <path d="M5 13l4 4L19 7"/>
            @break
        @case('x')
            <path d="M6 6l12 12M18 6L6 18"/>
            @break
        @case('chevron-right')
            <path d="M9 6l6 6-6 6"/>
            @break
        @case('chevron-left')
            <path d="M15 6l-6 6 6 6"/>
            @break
        @case('arrow-right')
            <path d="M5 12h14M13 6l6 6-6 6"/>
            @break
        @case('user')
            <circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0116 0"/>
            @break
        @case('users')
            <circle cx="9" cy="8" r="3.5"/><path d="M2.5 20a6.5 6.5 0 0113 0"/><path d="M16 4.5a3.5 3.5 0 010 7M18 14a6.5 6.5 0 013.5 6"/>
            @break
        @case('sliders')
            <path d="M4 6h9M17 6h3M4 12h3M11 12h9M4 18h11M19 18h1"/><circle cx="15" cy="6" r="2"/><circle cx="9" cy="12" r="2"/><circle cx="17" cy="18" r="2"/>
            @break
        @case('list')
            <path d="M9 6h12M9 12h12M9 18h12M4 6h.01M4 12h.01M4 18h.01"/>
            @break
        @case('shield')
            <path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>
            @break
        @case('lock')
            <rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 018 0v4"/>
            @break
        @case('logout')
            <path d="M15 4h4a1 1 0 011 1v14a1 1 0 01-1 1h-4"/><path d="M10 8l-4 4 4 4M6 12h10"/>
            @break
        @case('map-pin')
            <path d="M12 21s-7-6.2-7-11a7 7 0 0114 0c0 4.8-7 11-7 11z"/><circle cx="12" cy="10" r="2.5"/>
            @break
        @case('map')
            <path d="M9 4L3 6v14l6-2 6 2 6-2V4l-6 2-6-2z"/><path d="M9 4v14M15 6v14"/>
            @break
        @case('locate')
            <circle cx="12" cy="12" r="7"/><circle cx="12" cy="12" r="2.5"/><path d="M12 2v3M12 19v3M2 12h3M19 12h3"/>
            @break
        @case('clock')
            <circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>
            @break
        @case('sparkles')
            <path d="M11 3l1.8 4.7 4.7 1.8-4.7 1.8L11 16l-1.8-4.7L4.5 9.5l4.7-1.8z"/><path d="M18 14l.9 2.1 2.1.9-2.1.9L18 20l-.9-2.1-2.1-.9 2.1-.9z"/>
            @break
        @case('wrench')
            <path d="M14.5 4.5a4.5 4.5 0 00-5.6 5.6L3.5 15.5 3.5 20.5h5l5.4-5.4a4.5 4.5 0 005.6-5.6l-2.8 2.8-3-.5-.5-3z"/>
            @break
        @case('aircon')
            <rect x="2.5" y="4.5" width="19" height="9" rx="2"/><path d="M6 10.5h12M7 17v2.5M12 17v3.5M17 17v2.5"/>
            @break
        @case('play')
            <path d="M8 5l11 7-11 7z"/>
            @break
        @case('alert')
            <path d="M12 4l9.5 16h-19z"/><path d="M12 10v4M12 17h.01"/>
            @break
        @case('info')
            <circle cx="12" cy="12" r="9"/><path d="M12 11v5M12 8h.01"/>
            @break
        @case('help')
            <circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 114 2c-.9.6-1.5 1.1-1.5 2.2M12 17h.01"/>
            @break
        @case('copy')
            <rect x="8" y="8" width="12" height="12" rx="2"/><path d="M16 8V5a1 1 0 00-1-1H5a1 1 0 00-1 1v10a1 1 0 001 1h3"/>
            @break
        @case('cash')
            <rect x="2.5" y="6" width="19" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/>
            @break
        @case('hourglass')
            <path d="M6 3h12M6 21h12"/><path d="M7 3v2a5 5 0 0010 0V3M7 21v-2a5 5 0 0110 0v2"/>
            @break
        @case('image')
            <rect x="3" y="5" width="18" height="14" rx="2"/><circle cx="9" cy="10" r="1.8"/><path d="M21 16l-5-5-9 8"/>
            @break
        @case('ban')
            <circle cx="12" cy="12" r="9"/><path d="M5.6 5.6l12.8 12.8"/>
            @break
        @case('moon')
            <path d="M20.5 12.6A8.5 8.5 0 1 1 11.4 3.5a6.5 6.5 0 0 0 9.1 9.1z"/>
            @break
        @case('sun')
            <circle cx="12" cy="12" r="4"/><path d="M12 2.5v2M12 19.5v2M4.6 4.6l1.4 1.4M18 18l1.4 1.4M2.5 12h2M19.5 12h2M4.6 19.4L6 18M18 6l1.4-1.4"/>
            @break
        @case('qr')
            <rect x="3.5" y="3.5" width="6" height="6" rx="1"/><rect x="14.5" y="3.5" width="6" height="6" rx="1"/><rect x="3.5" y="14.5" width="6" height="6" rx="1"/><path d="M14.5 14.5h2.5v2.5M20.5 14.5v.01M14.5 20.5h.01M17.5 20.5h3v-3"/>
            @break
        @case('printer')
            <path d="M7 9V3.5h10V9"/><rect x="3.5" y="9" width="17" height="7.5" rx="2"/><path d="M7 14h10v6.5H7z"/>
            @break
        @case('download')
            <path d="M12 4v11M7.5 10.5L12 15l4.5-4.5"/><path d="M4.5 16.5v2a1.5 1.5 0 001.5 1.5h12a1.5 1.5 0 001.5-1.5v-2"/>
            @break
        @case('upload')
            <path d="M12 15V4M7.5 8.5L12 4l4.5 4.5"/><path d="M4.5 16.5v2a1.5 1.5 0 001.5 1.5h12a1.5 1.5 0 001.5-1.5v-2"/>
            @break
        @case('chart')
            <path d="M4 20h16"/><rect x="5.5" y="11" width="3" height="6" rx="1"/><rect x="10.5" y="6" width="3" height="11" rx="1"/><rect x="15.5" y="9" width="3" height="8" rx="1"/>
            @break
        @case('bell')
            <path d="M6 16V11a6 6 0 0112 0v5l1.5 2h-15z"/><path d="M10 20.5a2.2 2.2 0 004 0"/>
            @break
        @default
            <circle cx="12" cy="12" r="9"/>
    @endswitch
</svg>
