@extends('layouts.staff')

@section('title', 'Privacy request '.$dataRequest->reference_code)

@use('App\Enums\DataRequestStatus')
@use('App\Enums\DataRequestType')
@use('App\Support\PhoneNumber')

@section('content')
    <x-back :href="route('admin.data-requests.index')" :label="__('Privacy requests')" />

    <div class="flex items-start justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">{{ $dataRequest->request_type->label() }}</h1>
            <p class="font-mono text-slate-700">{{ $dataRequest->reference_code }}</p>
        </div>
        <span class="badge {{ $dataRequest->status->badgeClasses() }}">{{ $dataRequest->status->label() }}</span>
    </div>

    <section class="card mt-4">
        <h2 class="mb-2 font-semibold">{{ __('From the request') }}</h2>
        <dl class="grid grid-cols-3 gap-y-2 text-sm">
            <dt class="text-slate-600">{{ __('Name given') }}</dt>
            <dd class="col-span-2">{{ $dataRequest->full_name }}</dd>
            <dt class="text-slate-600">{{ __('Mobile') }}</dt>
            <dd class="col-span-2"><a class="link" href="tel:{{ $dataRequest->contact_number }}">{{ PhoneNumber::format($dataRequest->contact_number) }}</a></dd>
            <dt class="text-slate-600">{{ __('Received') }}</dt>
            <dd class="col-span-2">{{ $dataRequest->created_at->translatedFormat('M j, Y g:i A') }}</dd>
            @if ($dataRequest->details)
                <dt class="text-slate-600">{{ __('Details') }}</dt>
                <dd class="col-span-2 whitespace-pre-line">{{ $dataRequest->details }}</dd>
            @endif
        </dl>
        <p class="mt-3 rounded-lg bg-amber-50 p-3 text-sm text-amber-950">
            {{ __('Before acting, call the number on the customer record (not just the number above, if they differ) and confirm it is really them.') }}
        </p>
    </section>

    {{-- Data held about this person (to answer an access request) --}}
    <section class="card mt-4" aria-labelledby="held-heading">
        <h2 id="held-heading" class="mb-2 font-semibold">{{ __('Data on record') }}</h2>
        @if ($dataRequest->customer)
            @php($customer = $dataRequest->customer)
            <dl class="grid grid-cols-3 gap-y-2 text-sm">
                <dt class="text-slate-600">{{ __('Name') }}</dt>
                <dd class="col-span-2">{{ $customer->full_name }}</dd>
                <dt class="text-slate-600">{{ __('Mobile') }}</dt>
                <dd class="col-span-2">{{ $customer->contact_number ? PhoneNumber::format($customer->contact_number) : '—' }}</dd>
                <dt class="text-slate-600">{{ __('Address') }}</dt>
                <dd class="col-span-2">{{ $customer->address ?? '—' }}</dd>
                <dt class="text-slate-600">{{ __('Area') }}</dt>
                <dd class="col-span-2">{{ $customer->area->area_name }}</dd>
                <dt class="text-slate-600">{{ __('First recorded') }}</dt>
                <dd class="col-span-2">{{ $customer->created_at->translatedFormat('M j, Y') }}</dd>
            </dl>

            @if ($customer->units->isNotEmpty())
                <h3 class="mt-4 text-sm font-semibold">{{ __('Units') }}</h3>
                <ul class="mt-1 list-disc pl-5 text-sm">
                    @foreach ($customer->units as $unit)
                        <li>{{ $unit->label() }}{{ $unit->bought_at_citi ? ' · '.__('bought at Citi Hardware') : '' }}{{ $unit->citi_receipt_no ? ' ('.__('receipt :number', ['number' => $unit->citi_receipt_no]).')' : '' }}</li>
                    @endforeach
                </ul>
            @endif

            <h3 class="mt-4 text-sm font-semibold">{{ __('Bookings (:count)', ['count' => $bookings->count()]) }}</h3>
            <ul class="mt-1 space-y-1 text-sm">
                @foreach ($bookings as $booking)
                    <li>
                        <span class="font-mono">{{ $booking->reference_code }}</span> ·
                        {{ $booking->services->pluck('type_name')->join(' + ') }} ·
                        {{ ($booking->scheduled_date ?? $booking->preferred_date)->translatedFormat('M j, Y') }} ·
                        {{ $booking->status->label() }}
                        @if ($booking->report?->amount_paid)
                            {{ __('· paid ₱:amount', ['amount' => number_format((float) $booking->report->amount_paid, 2)]) }}
                        @endif
                    </li>
                @endforeach
            </ul>
        @else
            <p class="text-sm text-slate-700">{{ __('No customer record has this mobile number. Call the person to check whether they used another number.') }}</p>
        @endif
    </section>

    @if ($dataRequest->status === DataRequestStatus::Pending)
        <section class="card mt-4" aria-labelledby="resolve-heading">
            <h2 id="resolve-heading" class="font-semibold">{{ __('Resolve') }}</h2>
            <x-error-summary />
            <form method="POST" action="{{ route('admin.data-requests.resolve', $dataRequest) }}" class="mt-3 space-y-4"
                  @if ($dataRequest->request_type === DataRequestType::Deletion) data-confirm="{{ __('Resolve this request? If completed, the customer\'s name, number and address are removed and cannot be restored.') }}" @endif>
                @csrf
                <fieldset>
                    <legend class="label">{{ __('Decision') }}</legend>
                    <div class="grid grid-cols-2 gap-2">
                        <div>
                            <input type="radio" class="peer sr-only" id="decision-complete" name="decision" value="complete" @checked(old('decision', 'complete') === 'complete') required>
                            <label for="decision-complete" class="choice">{{ __('Completed') }}</label>
                        </div>
                        <div>
                            <input type="radio" class="peer sr-only" id="decision-reject" name="decision" value="reject" @checked(old('decision') === 'reject')>
                            <label for="decision-reject" class="choice">{{ __('Reject') }}</label>
                        </div>
                    </div>
                </fieldset>
                <div>
                    <label for="resolution_note" class="label">{{ __('What was done') }}</label>
                    <input type="text" id="resolution_note" name="resolution_note" class="input" maxlength="255" required
                           placeholder="{{ match ($dataRequest->request_type) { DataRequestType::Access => __('e.g. read the data to the customer by phone'), DataRequestType::Correction => __('e.g. corrected the address'), DataRequestType::Deletion => __('e.g. personal data removed') } }}"
                           value="{{ old('resolution_note') }}">
                </div>
                <div class="flex items-start gap-3">
                    <input type="checkbox" id="confirm_identity" name="confirm_identity" value="1" class="mt-1 h-5 w-5 accent-brand-800" required>
                    <label for="confirm_identity" class="text-sm">{{ __('I confirmed the person\'s identity by calling the number on record.') }}</label>
                </div>
                @if ($dataRequest->request_type === DataRequestType::Deletion && $dataRequest->customer)
                    <div class="flex items-start gap-3 rounded-lg bg-rose-50 p-3">
                        <input type="checkbox" id="confirm_delete" name="confirm_delete" value="1" class="mt-1 h-5 w-5 accent-rose-700">
                        <label for="confirm_delete" class="text-sm text-rose-950">
                            {{ __('If completed: remove this customer\'s name, mobile number and addresses from all records. Job and payment totals stay, without personal details.') }}
                        </label>
                    </div>
                @endif
                <button type="submit" class="btn btn-primary w-full">{{ __('Save decision') }}</button>
            </form>
        </section>
    @else
        <section class="card mt-4">
            <p class="text-sm">{{ __(':status by :name on :when.', ['status' => $dataRequest->status->label(), 'name' => $dataRequest->handledBy?->full_name ?? '—', 'when' => $dataRequest->handled_at?->translatedFormat('M j, Y g:i A')]) }}</p>
            <p class="mt-1 text-sm text-slate-700">{{ $dataRequest->resolution_note }}</p>
        </section>
    @endif
@endsection
