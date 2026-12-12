{{-- One suggestion of the "Not sure what you need?" helper (components/service-helper). --}}
<div class="helper-result">
    @if ($service)
        <p class="flex items-center gap-2 font-semibold">
            <x-icon :name="$service->icon()" class="h-5 w-5 text-brand-700" />
            {{ __('We suggest: :service', ['service' => __($service->type_name)]) }}
        </p>
        <p class="mt-1 text-sm text-slate-600">{{ $why }}</p>
        <button type="button" class="btn btn-primary btn-sm js-only mt-3" data-helper-pick="{{ $service->service_type_id }}">
            <x-icon name="check" class="h-4 w-4" /> {{ __('Pick :service', ['service' => __($service->type_name)]) }}
        </button>
        <noscript><p class="mt-2 text-sm font-medium">{{ __('Tick it in the list above.') }}</p></noscript>
    @else
        <p class="text-sm">{{ __('Please call the shop and we will help you choose.') }}</p>
    @endif
</div>
