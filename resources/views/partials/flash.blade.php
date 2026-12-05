@if (session('status'))
    <div role="status" class="mb-4 flex items-start gap-3 rounded-2xl bg-emerald-50 p-4 font-semibold text-emerald-900 ring-1 ring-emerald-300">
        <x-icon name="check" class="text-emerald-700" />
        <span>{{ session('status') }}</span>
    </div>
@endif

@if (session('error'))
    <div role="alert" class="mb-4 flex items-start gap-3 rounded-2xl bg-rose-50 p-4 font-semibold text-rose-900 ring-1 ring-rose-300">
        <x-icon name="alert" class="text-rose-700" />
        <span>{{ session('error') }}</span>
    </div>
@endif
