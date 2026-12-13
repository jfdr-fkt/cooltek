@extends('layouts.staff')

@section('title', $customer->full_name)

@use('App\Support\PhoneNumber')

@section('content')
    @php($removed = $customer->isRemoved())

    <x-back :href="route('admin.customers.index')" :label="__('Customers')" />

    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-semibold">{{ $customer->full_name }}</h1>
            <p class="text-slate-600">{{ __('Customer since :date', ['date' => $customer->created_at->translatedFormat('M j, Y')]) }}</p>
        </div>
        @unless ($removed)
            <a href="{{ route('admin.customers.edit', $customer) }}" class="btn btn-secondary btn-sm shrink-0">{{ __('Edit') }}</a>
        @endunless
    </div>

    @if ($removed)
        <p class="mt-4 rounded-xl bg-slate-100 p-3 text-sm text-slate-800">{{ __('This customer\'s personal data was removed. The record stays so the job counts and reports stay right.') }}</p>
    @else
        <section class="card mt-4" aria-labelledby="contact-heading">
            <h2 id="contact-heading" class="sr-only">{{ __('Details') }}</h2>
            <ul class="space-y-3">
                <li class="flex items-center gap-3">
                    <span class="list-icon"><x-icon name="phone" /></span>
                    @if ($customer->contact_number)
                        <a href="tel:{{ $customer->contact_number }}" class="link">{{ PhoneNumber::format($customer->contact_number) }}</a>
                    @else
                        <span class="text-slate-600">{{ __('No mobile number') }}</span>
                    @endif
                </li>
                <li class="flex items-center gap-3">
                    <span class="list-icon"><x-icon name="map-pin" /></span>
                    <span class="min-w-0">
                        <span class="block">{{ $customer->address ?? __('No address recorded') }}</span>
                        <span class="block text-sm text-slate-600">{{ $customer->area->area_name }}</span>
                    </span>
                </li>
            </ul>
        </section>
    @endif

    <section class="mt-6" aria-labelledby="units-heading">
        <div class="flex items-center justify-between gap-3">
            <h2 id="units-heading" class="section-title mb-0">{{ __('Aircons') }}</h2>
            @unless ($removed)
                <a href="{{ route('admin.units.create', $customer) }}" class="btn btn-soft btn-sm"><x-icon name="plus" class="h-5 w-5" /> {{ __('Add aircon') }}</a>
            @endunless
        </div>

        <div class="stagger mt-2 space-y-2.5">
            @forelse ($customer->units as $unit)
                <article class="card">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <h3 class="font-semibold">{{ $unit->label() }}</h3>
                            <p class="text-sm text-slate-600">
                                {{ collect([
                                    $unit->bought_at_citi ? ($unit->citi_receipt_no ? __('Bought at Citi Hardware (receipt :number)', ['number' => $unit->citi_receipt_no]) : __('Bought at Citi Hardware')) : null,
                                    $unit->purchase_date ? __('bought :date', ['date' => $unit->purchase_date->translatedFormat('M j, Y')]) : null,
                                    $unit->install_date ? ($unit->installed_by_shop ? __('installed by the shop :date', ['date' => $unit->install_date->translatedFormat('M j, Y')]) : __('installed :date', ['date' => $unit->install_date->translatedFormat('M j, Y')])) : ($unit->installed_by_shop ? __('installed by the shop') : null),
                                    $unit->bookings_count ? __('Bookings: :jobs', ['jobs' => $unit->bookings_count]) : null,
                                ])->filter()->join(' · ') ?: __('No other details') }}
                            </p>
                        </div>
                        <a href="{{ route('admin.units.edit', $unit) }}" class="btn btn-secondary btn-sm shrink-0">{{ __('Edit') }}</a>
                    </div>

                    @if ($unit->warranties->isNotEmpty() || $unit->activeStickers->isNotEmpty())
                        <ul class="mt-3 space-y-1.5 border-t border-line pt-3 text-sm">
                            @foreach ($unit->warranties as $warranty)
                                @php($warrantyStatus = $warranty->currentStatus())
                                <li class="flex items-start justify-between gap-3">
                                    <span class="min-w-0">
                                        <span class="block">{{ $warranty->warranty_type->label() }}</span>
                                        <span class="block text-slate-600">{{ __('until :date', ['date' => $warranty->end_date->translatedFormat('M j, Y')]) }}</span>
                                    </span>
                                    <span class="badge shrink-0 {{ $warrantyStatus->badgeClasses() }}">{{ $warrantyStatus->label() }}</span>
                                </li>
                            @endforeach
                            @foreach ($unit->activeStickers as $sticker)
                                <li class="flex items-center gap-2 text-slate-700"><x-icon name="qr" class="h-5 w-5" /> {{ __('QR sticker :code', ['code' => $sticker->short_code]) }}</li>
                            @endforeach
                        </ul>
                    @endif
                </article>
            @empty
                <p class="card text-slate-700">{{ __('No aircons recorded yet.') }}</p>
            @endforelse
        </div>
    </section>

    <section class="mt-6" aria-labelledby="bookings-heading">
        <h2 id="bookings-heading" class="section-title">{{ __('Bookings (:count)', ['count' => $customer->bookings_count]) }}</h2>
        <div class="stagger space-y-2.5">
            @forelse ($bookings as $booking)
                <a href="{{ route('admin.bookings.show', $booking) }}" class="card-link flex items-center gap-3">
                    <span class="min-w-0 flex-1">
                        <span class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold">{{ $booking->servicesLabel() }}</span>
                            <x-status-badge :status="$booking->status" />
                        </span>
                        <span class="mt-0.5 block text-sm text-slate-600">
                            {{ ($booking->scheduled_date ?? $booking->preferred_date)->translatedFormat('M j, Y') }} · <span class="font-mono">{{ $booking->reference_code }}</span>
                            @if ($booking->report?->amount_paid)
                                {{ __('· paid ₱:amount', ['amount' => number_format((float) $booking->report->amount_paid, 2)]) }}
                            @endif
                        </span>
                    </span>
                    <x-icon name="chevron-right" class="shrink-0 text-slate-400" />
                </a>
            @empty
                <p class="card text-slate-700">{{ __('No bookings yet.') }}</p>
            @endforelse
        </div>
        @if ($customer->bookings_count > $bookings->count())
            <p class="mt-2 text-sm text-slate-600">{{ __('Showing the latest :shown.', ['shown' => $bookings->count()]) }}</p>
        @endif
    </section>

    @unless ($removed)
        <section class="card mt-8" aria-labelledby="remove-heading">
            @if ($customer->bookings_count === 0)
                <h2 id="remove-heading" class="font-semibold">{{ __('Delete customer') }}</h2>
                <p class="mt-1 text-sm text-slate-700">{{ __('For a duplicate or a mistake. The customer, their aircons and warranties are deleted for good.') }}</p>
                <form method="POST" action="{{ route('admin.customers.destroy', $customer) }}" class="mt-3" data-hold="{{ __('Delete this customer and their aircons?') }}">
                    @csrf
                    @method('DELETE')
                    <button type="submit" class="btn btn-danger w-full">{{ __('Delete customer') }}</button>
                </form>
            @else
                <h2 id="remove-heading" class="font-semibold">{{ __('Remove personal data') }}</h2>
                <p class="mt-1 text-sm text-slate-700">{{ __('This customer has bookings, so the record stays for the reports. This erases their name, mobile number and addresses for good; job and payment totals stay.') }}</p>
                <form method="POST" action="{{ route('admin.customers.remove-personal-data', $customer) }}" class="mt-3" data-hold="{{ __('Remove this customer\'s personal data? This cannot be undone.') }}">
                    @csrf
                    <button type="submit" class="btn btn-danger w-full">{{ __('Remove personal data') }}</button>
                </form>
            @endif
        </section>
    @endunless
@endsection
