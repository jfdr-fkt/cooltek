@extends('layouts.staff')

@php($editing = $unit->exists)

@section('title', $editing ? __('Edit aircon') : __('Add aircon'))

@section('content')
    @php($today = now()->format('Y-m-d'))

    <x-back :href="route('admin.customers.show', $customer)" :label="$customer->full_name" />
    <h1 class="text-2xl font-semibold">{{ $editing ? __('Edit aircon') : __('Add aircon') }}</h1>

    <x-error-summary />

    <form method="POST" action="{{ $editing ? route('admin.units.update', $unit) : route('admin.units.store', $customer) }}" class="mt-4 space-y-5">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="card space-y-5">
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="brand" class="label">{{ __('Brand') }}</label>
                    <input type="text" id="brand" name="brand" class="input" maxlength="50" autocomplete="off" placeholder="{{ __('e.g. Carrier') }}" required value="{{ old('brand', $unit->brand) }}">
                    <x-field-error name="brand" />
                </div>
                <div>
                    <label for="model" class="label">{{ __('Model') }}</label>
                    <input type="text" id="model" name="model" class="input" maxlength="80" autocomplete="off" placeholder="{{ __('e.g. 1.5 HP split type') }}" required value="{{ old('model', $unit->model) }}">
                    <x-field-error name="model" />
                </div>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="purchase_date" class="label">{{ __('Date bought') }} <span class="font-normal text-slate-600">{{ __('(optional)') }}</span></label>
                    <input type="date" id="purchase_date" name="purchase_date" class="input" min="2000-01-01" max="{{ $today }}" value="{{ old('purchase_date', $unit->purchase_date?->format('Y-m-d')) }}">
                    <x-field-error name="purchase_date" />
                </div>
                <div>
                    <label for="install_date" class="label">{{ __('Date installed') }} <span class="font-normal text-slate-600">{{ __('(optional)') }}</span></label>
                    <input type="date" id="install_date" name="install_date" class="input" min="2000-01-01" max="{{ $today }}" value="{{ old('install_date', $unit->install_date?->format('Y-m-d')) }}">
                    <x-field-error name="install_date" />
                </div>
            </div>

            <div class="flex items-start gap-3">
                <input type="checkbox" id="installed_by_shop" name="installed_by_shop" value="1" class="check" @checked(old('installed_by_shop', $unit->installed_by_shop))>
                <label for="installed_by_shop" class="font-semibold">{{ __('Installed by the shop') }}</label>
            </div>

            <div class="flex items-start gap-3">
                <input type="checkbox" id="bought_at_citi" name="bought_at_citi" value="1" class="check" @checked(old('bought_at_citi', $unit->bought_at_citi))>
                <label for="bought_at_citi" class="font-semibold">{{ __('Bought at Citi Hardware') }}</label>
            </div>

            <div>
                <label for="citi_receipt_no" class="label">{{ __('Citi Hardware receipt number') }} <span class="font-normal text-slate-600">{{ __('(optional)') }}</span></label>
                <input type="text" id="citi_receipt_no" name="citi_receipt_no" class="input" maxlength="30" autocomplete="off" value="{{ old('citi_receipt_no', $unit->citi_receipt_no) }}">
                <x-field-error name="citi_receipt_no" />
            </div>
        </div>

        <p class="text-sm text-slate-600">{{ __('The Citi Hardware warranty is worked out from these details: 1 year on parts and 5 years on the compressor from the installation date, if the shop installed it.') }}</p>

        <button type="submit" class="btn btn-primary btn-lg w-full"><x-icon name="check" /> {{ $editing ? __('Save changes') : __('Add aircon') }}</button>
    </form>

    @if ($editing)
        <section class="card mt-8" aria-labelledby="delete-heading">
            <h2 id="delete-heading" class="font-semibold">{{ __('Delete aircon') }}</h2>
            @if ($canDelete)
                <p class="mt-1 text-sm text-slate-700">{{ __('For a mistake. The aircon and its warranties are deleted for good.') }}</p>
                <form method="POST" action="{{ route('admin.units.destroy', $unit) }}" class="mt-3" data-hold="{{ __('Delete this aircon?') }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger w-full">{{ __('Delete aircon') }}</button>
                </form>
            @else
                <p class="mt-1 text-sm text-slate-700">{{ __('Jobs or a QR sticker point to this aircon, so it stays on record.') }}</p>
            @endif
        </section>
    @endif
@endsection
