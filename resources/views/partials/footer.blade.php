<footer class="page-part border-t border-line bg-canvas text-slate-700">
    <div class="mx-auto max-w-xl px-4 pt-6 pb-[calc(1.5rem+env(safe-area-inset-bottom))] text-[0.9375rem] lg:grid lg:max-w-6xl lg:grid-cols-[1fr_auto] lg:gap-x-12 lg:px-6 lg:pt-8">
        <div>
        <p class="font-semibold text-ink">{{ config('cooltek.business.name') }}</p>
        <address class="mt-0.5 text-slate-600 not-italic">
            {{ config('cooltek.business.address') }}
            @if (config('cooltek.business.phone'))
                <br><a class="link" href="tel:{{ preg_replace('/\D/', '', config('cooltek.business.phone')) }}">{{ config('cooltek.business.phone') }}</a>
            @endif
            @if (config('cooltek.business.email'))
                <br><a class="link" href="mailto:{{ config('cooltek.business.email') }}">{{ config('cooltek.business.email') }}</a>
            @endif
        </address>
        </div>

        {{-- Links flow on as few lines as fit; each keeps a tap area about 35px tall. --}}
        <nav aria-label="{{ __('More links') }}" class="mt-3 lg:mt-0 lg:max-w-md">
            <ul class="flex flex-wrap gap-x-5 lg:justify-end">
                <li><a class="inline-block py-1.5 hover:text-ink hover:underline" href="{{ route('track.create') }}">{{ __('Track my booking') }}</a></li>
                <li><a class="inline-block py-1.5 hover:text-ink hover:underline" href="{{ route('legal.privacy') }}">{{ __('Privacy') }}</a></li>
                <li><a class="inline-block py-1.5 hover:text-ink hover:underline" href="{{ route('legal.terms') }}">{{ __('Terms') }}</a></li>
                <li><a class="inline-block py-1.5 hover:text-ink hover:underline" href="{{ route('legal.refunds') }}">{{ __('Refunds') }}</a></li>
                <li><a class="inline-block py-1.5 hover:text-ink hover:underline" href="{{ route('legal.cookies') }}">{{ __('Cookies') }}</a></li>
                <li><a class="inline-block py-1.5 hover:text-ink hover:underline" href="{{ route('data-requests.create') }}">{{ __('My data') }}</a></li>
                <li><a class="inline-block py-1.5 hover:text-ink hover:underline" href="{{ route('login') }}">{{ __('Staff login') }}</a></li>
            </ul>
        </nav>
        <p class="mt-2 text-sm text-slate-600 lg:col-span-2 lg:mt-6">© {{ now()->year }} {{ config('cooltek.business.short_name') }}</p>
    </div>
</footer>
