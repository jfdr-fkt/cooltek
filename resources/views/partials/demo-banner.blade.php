@if (config('cooltek.demo.enabled'))
    {{-- Online demo: nobody should mistake it for the real shop or expect a real visit. --}}
    <div class="bg-amber-400 px-4 py-1.5 text-center text-sm font-bold text-amber-950" role="note">
        Demo for a school project. Bookings here are not real.
    </div>
@endif
