@if (config('cooltek.demo.enabled'))
    {{-- Online demo: nobody should mistake it for the real shop or expect a real visit. --}}
    <div class="border-b border-amber-200 bg-amber-50 px-4 py-1.5 text-center text-sm font-medium text-amber-900" role="note">
        {{ __('Demo for a school project. Bookings here are not real.') }}
    </div>
@endif
