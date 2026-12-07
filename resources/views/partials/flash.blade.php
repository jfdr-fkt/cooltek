@if (session('status'))
    <div role="status" class="rise mb-4 flex items-start gap-3 rounded-2xl bg-emerald-50 p-4 font-medium text-emerald-900 ring-1 ring-emerald-200">
        <x-icon name="check" class="shrink-0 text-emerald-700" />
        <span>{{ session('status') }}</span>
    </div>
@endif

@if (session('error'))
    <div role="alert" class="rise mb-4 flex items-start gap-3 rounded-2xl bg-rose-50 p-4 font-medium text-rose-900 ring-1 ring-rose-200">
        <x-icon name="alert" class="shrink-0 text-rose-700" />
        <span>{{ session('error') }}</span>
    </div>
@endif
