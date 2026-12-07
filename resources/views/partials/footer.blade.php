<footer class="border-t border-line bg-canvas text-slate-700">
    <div class="mx-auto max-w-xl px-4 pt-8 pb-10">
        <p class="font-semibold text-ink">{{ config('cooltek.business.name') }}</p>
        <address class="mt-1 not-italic">
            {{ config('cooltek.business.address') }}
            @if (config('cooltek.business.phone'))
                <br><a class="link" href="tel:{{ preg_replace('/\D/', '', config('cooltek.business.phone')) }}">{{ config('cooltek.business.phone') }}</a>
            @endif
            @if (config('cooltek.business.email'))
                <br><a class="link" href="mailto:{{ config('cooltek.business.email') }}">{{ config('cooltek.business.email') }}</a>
            @endif
        </address>

        <nav aria-label="More links" class="mt-6">
            <ul class="grid grid-cols-2 gap-x-4 gap-y-3">
                <li><a class="block py-1 hover:text-ink hover:underline"href="{{ route('track.create') }}">Track my booking</a></li>
                <li><a class="block py-1 hover:text-ink hover:underline"href="{{ route('legal.privacy') }}">Privacy</a></li>
                <li><a class="block py-1 hover:text-ink hover:underline"href="{{ route('legal.terms') }}">Terms</a></li>
                <li><a class="block py-1 hover:text-ink hover:underline"href="{{ route('legal.refunds') }}">Refunds</a></li>
                <li><a class="block py-1 hover:text-ink hover:underline"href="{{ route('legal.cookies') }}">Cookies</a></li>
                <li><a class="block py-1 hover:text-ink hover:underline"href="{{ route('data-requests.create') }}">My data</a></li>
                <li><a class="block py-1 hover:text-ink hover:underline"href="{{ route('login') }}">Staff login</a></li>
            </ul>
        </nav>
        <p class="mt-6 text-sm text-slate-600">© {{ now()->year }} {{ config('cooltek.business.name') }}</p>
    </div>
</footer>
