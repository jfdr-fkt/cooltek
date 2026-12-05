<footer class="mt-8 bg-brand-900 text-brand-100">
    <div class="mx-auto max-w-xl px-4 py-6">
        <p class="font-bold text-white">{{ config('cooltek.business.name') }}</p>
        <address class="mt-1 not-italic">
            {{ config('cooltek.business.address') }}
            @if (config('cooltek.business.phone'))
                <br><a class="font-semibold text-white underline" href="tel:{{ preg_replace('/\D/', '', config('cooltek.business.phone')) }}">{{ config('cooltek.business.phone') }}</a>
            @endif
            @if (config('cooltek.business.email'))
                <br><a class="font-semibold text-white underline" href="mailto:{{ config('cooltek.business.email') }}">{{ config('cooltek.business.email') }}</a>
            @endif
        </address>

        <nav aria-label="Policies" class="mt-4">
            <ul class="flex flex-wrap gap-x-4 gap-y-2 font-semibold">
                <li><a class="text-white underline" href="{{ route('legal.privacy') }}">Privacy</a></li>
                <li><a class="text-white underline" href="{{ route('legal.terms') }}">Terms</a></li>
                <li><a class="text-white underline" href="{{ route('legal.refunds') }}">Refunds</a></li>
                <li><a class="text-white underline" href="{{ route('legal.cookies') }}">Cookies</a></li>
                <li><a class="text-white underline" href="{{ route('data-requests.create') }}">My data</a></li>
                <li><a class="text-white underline" href="{{ route('login') }}">Staff</a></li>
            </ul>
        </nav>
        <p class="mt-4 text-sm">© {{ now()->year }} {{ config('cooltek.business.name') }}</p>
    </div>
</footer>
