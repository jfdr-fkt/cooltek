@extends('layouts.staff')

@section('title', 'Booking '.$booking->reference_code)

@use('App\Enums\BookingStatus')
@use('App\Enums\DayLevel')
@use('App\Enums\UserRole')
@use('App\Support\PhoneNumber')

@php
    $status = $booking->status;
    $dayIsFull = in_array($dayInfo['level'], [DayLevel::Full, DayLevel::Closed], true);
    $assignedId = $booking->technicians->first()?->user_id;
    $isNew = in_array($status, [BookingStatus::Pending, BookingStatus::Waitlisted], true);
    $onSchedule = in_array($status, [BookingStatus::Confirmed, BookingStatus::Scheduled, BookingStatus::Delayed], true);
    $phone = $booking->customer->contact_number;
    $mapsQuery = urlencode($booking->service_address.', '.$booking->area->area_name.', Davao del Norte, Philippines');
    $back = $isNew ? route('admin.requests.index', $status === BookingStatus::Waitlisted ? ['tab' => 'waitlist'] : []) : route('admin.schedule', ['date' => $booking->effectiveDate()->format('Y-m-d')]);
@endphp

@section('content')
    <x-back :href="$back" :label="$isNew ? 'Requests' : 'Schedule'" />

    <div class="flex items-start justify-between gap-3">
        <div class="min-w-0">
            <h1 class="text-2xl font-extrabold">{{ $booking->customer->full_name }}</h1>
            <p class="font-mono font-semibold text-slate-600">{{ $booking->reference_code }}</p>
        </div>
        <x-status-badge :status="$status" class="text-sm" />
    </div>

    <x-error-summary />

    @if ($phone && ! $status->isFinal())
        <div class="mt-4 grid grid-cols-2 gap-2">
            <a href="tel:{{ $phone }}" class="btn btn-primary"><x-icon name="phone" /> Call</a>
            <a href="https://www.google.com/maps/search/?api=1&query={{ $mapsQuery }}" class="btn btn-secondary" target="_blank" rel="noopener noreferrer">
                <x-icon name="map-pin" /> Map<span class="sr-only"> (opens Google Maps in a new tab)</span>
            </a>
        </div>
    @endif

    {{-- The job at a glance --}}
    <section class="card mt-4" aria-labelledby="details-heading">
        <h2 id="details-heading" class="sr-only">Details</h2>
        <ul class="space-y-3">
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon :name="$booking->serviceType->icon()" /></span>
                <span class="font-semibold">{{ $booking->serviceType->type_name }} · {{ $booking->units_count }} {{ Str::plural('unit', $booking->units_count) }}</span>
            </li>
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon name="calendar" /></span>
                <span>
                    @if ($booking->scheduled_date)
                        <span class="block font-semibold">{{ $booking->scheduled_date->format('D, M j') }} · {{ $booking->timeLabel() }}</span>
                        <span class="block text-sm text-slate-600">Asked for {{ $booking->preferred_date->format('D, M j') }}</span>
                    @else
                        <span class="block font-semibold">Asked for {{ $booking->preferred_date->format('D, M j') }}</span>
                    @endif
                </span>
            </li>
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon name="map-pin" /></span>
                <span>
                    <span class="block font-semibold">{{ $booking->service_address }}</span>
                    <span class="block text-sm text-slate-600">{{ $booking->area->area_name }}</span>
                </span>
            </li>
            @if ($phone)
                <li class="flex items-center gap-3">
                    <span class="list-icon"><x-icon name="phone" /></span>
                    <span class="font-semibold">{{ PhoneNumber::format($phone) }}</span>
                </li>
            @endif
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon name="user" /></span>
                <span class="font-semibold">{{ $booking->technicians->pluck('full_name')->join(', ') ?: 'No technician yet' }}</span>
            </li>
        </ul>

        @if ($booking->problem_description)
            <div class="mt-4 rounded-xl bg-amber-50 p-3 ring-1 ring-amber-200">
                <p class="text-sm font-bold text-amber-900">Customer says</p>
                <p class="whitespace-pre-line">{{ $booking->problem_description }}</p>
            </div>
        @endif
        @if ($booking->admin_note)
            <div class="mt-3 rounded-xl bg-slate-100 p-3">
                <p class="text-sm font-bold text-slate-700">Staff note</p>
                <p>{{ $booking->admin_note }}</p>
            </div>
        @endif

        <p class="mt-4 text-sm text-slate-600">
            Received {{ $booking->created_at->format('M j, g:i A') }} via {{ $booking->source->label() }}@if ($booking->confirmedBy) · confirmed by {{ $booking->confirmedBy->full_name }}@endif
        </p>
    </section>

    @unless ($status->isFinal())
        <section class="card mt-4" aria-labelledby="day-heading">
            <h2 id="day-heading" class="mb-2 font-bold">{{ $booking->effectiveDate()->format('l, M j') }}</h2>
            <x-level-bar :info="$dayInfo" :service="$booking->serviceType" />
        </section>
    @endunless

    {{-- New request: confirm, waitlist or decline --}}
    @if ($isNew)
        <section class="card mt-4 ring-2 ring-brand-600" aria-labelledby="confirm-heading">
            <h2 id="confirm-heading" class="text-lg font-extrabold">Accept this job</h2>
            <form method="POST" action="{{ route('admin.bookings.confirm', $booking) }}" class="mt-3 space-y-4">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="scheduled_date" class="label">Day</label>
                        <input type="date" id="scheduled_date" name="scheduled_date" class="input" required
                               min="{{ now()->format('Y-m-d') }}" value="{{ old('scheduled_date', max($booking->preferred_date->format('Y-m-d'), now()->format('Y-m-d'))) }}">
                        <x-field-error name="scheduled_date" />
                    </div>
                    <div>
                        <label for="scheduled_time" class="label">Time</label>
                        <input type="time" id="scheduled_time" name="scheduled_time" class="input" required step="900" value="{{ old('scheduled_time', '09:00') }}">
                        <x-field-error name="scheduled_time" />
                    </div>
                </div>
                <div>
                    <label for="technician_id" class="label">Technician</label>
                    <select id="technician_id" name="technician_id" class="input">
                        <option value="">Decide later</option>
                        @foreach ($staff as $person)
                            <option value="{{ $person->user_id }}" @selected((int) old('technician_id') === $person->user_id)>{{ $person->full_name }}{{ $person->role === UserRole::Admin ? ' (admin)' : '' }}</option>
                        @endforeach
                    </select>
                </div>

                <input type="hidden" name="override" value="0">
                @if ($dayIsFull || $errors->has('override'))
                    <div class="flex items-start gap-3 rounded-xl bg-amber-50 p-3 ring-1 ring-amber-300">
                        <input type="checkbox" id="override" name="override" value="1" class="check" @checked(old('override'))>
                        <label for="override" class="font-semibold text-amber-950">The day is {{ strtolower($dayInfo['level']->label()) }}. Accept anyway.</label>
                    </div>
                    <x-field-error name="override" />
                @endif

                <button type="submit" class="btn btn-success btn-lg w-full"><x-icon name="check" /> Confirm booking</button>
            </form>
        </section>

        @if ($status === BookingStatus::Pending)
            <form method="POST" action="{{ route('admin.bookings.waitlist', $booking) }}" class="mt-3">
                @csrf
                <button type="submit" class="btn btn-secondary w-full"><x-icon name="hourglass" /> Put on waiting list</button>
            </form>
        @endif

        <details class="card group mt-3" @if ($errors->has('reason')) open @endif>
            <summary class="flex cursor-pointer list-none items-center justify-between font-bold text-rose-800">
                <span class="flex items-center gap-2"><x-icon name="x" /> Decline request</span>
                <x-icon name="chevron-right" class="transition group-open:rotate-90" />
            </summary>
            <form method="POST" action="{{ route('admin.bookings.decline', $booking) }}" class="mt-4 space-y-3" data-confirm="Decline this request?">
                @csrf
                <label for="decline-reason" class="label">Reason</label>
                <input type="text" id="decline-reason" name="reason" class="input" maxlength="255" required placeholder="e.g. outside our area">
                <x-field-error name="reason" />
                <button type="submit" class="btn btn-danger w-full">Decline</button>
            </form>
        </details>
    @endif

    {{-- On the schedule: technician, move, cancel --}}
    @if ($onSchedule)
        <section @class(['card mt-4', 'ring-2 ring-rose-400' => ! $assignedId]) aria-labelledby="assign-heading">
            <h2 id="assign-heading" class="text-lg font-extrabold">{{ $assignedId ? 'Technician' : 'Pick a technician' }}</h2>
            <form method="POST" action="{{ route('admin.bookings.assign', $booking) }}" class="mt-3 flex gap-2">
                @csrf
                <label for="assign-technician" class="sr-only">Technician</label>
                <select id="assign-technician" name="technician_id" class="input" required>
                    <option value="">Choose…</option>
                    @foreach ($staff as $person)
                        <option value="{{ $person->user_id }}" @selected($assignedId === $person->user_id)>{{ $person->full_name }}{{ $person->role === UserRole::Admin ? ' (admin)' : '' }}</option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-primary shrink-0">Save</button>
            </form>
        </section>

        <details class="card group mt-3" @if ($errors->has('override')) open @endif>
            <summary class="flex cursor-pointer list-none items-center justify-between font-bold">
                <span class="flex items-center gap-2"><x-icon name="calendar" class="text-brand-700" /> Move to another day or time</span>
                <x-icon name="chevron-right" class="transition group-open:rotate-90" />
            </summary>
            <form method="POST" action="{{ route('admin.bookings.reschedule', $booking) }}" class="mt-4 space-y-4">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label for="re-date" class="label">Day</label>
                        <input type="date" id="re-date" name="scheduled_date" class="input" required min="{{ now()->format('Y-m-d') }}" value="{{ old('scheduled_date', $booking->scheduled_date?->format('Y-m-d')) }}">
                    </div>
                    <div>
                        <label for="re-time" class="label">Time</label>
                        <input type="time" id="re-time" name="scheduled_time" class="input" required step="900" value="{{ old('scheduled_time', $booking->scheduled_time) }}">
                    </div>
                </div>
                <input type="hidden" name="override" value="0">
                @if ($errors->has('override'))
                    <div class="flex items-start gap-3 rounded-xl bg-amber-50 p-3 ring-1 ring-amber-300">
                        <input type="checkbox" id="re-override" name="override" value="1" class="check">
                        <label for="re-override" class="font-semibold text-amber-950">That day is full. Move it anyway.</label>
                    </div>
                @endif
                <button type="submit" class="btn btn-primary w-full">Save new time</button>
            </form>
        </details>
    @endif

    @if ($onSchedule || $status === BookingStatus::InProgress)
        <details class="card group mt-3">
            <summary class="flex cursor-pointer list-none items-center justify-between font-bold text-rose-800">
                <span class="flex items-center gap-2"><x-icon name="x" /> Cancel booking</span>
                <x-icon name="chevron-right" class="transition group-open:rotate-90" />
            </summary>
            <form method="POST" action="{{ route('admin.bookings.cancel', $booking) }}" class="mt-4 space-y-3" data-confirm="Cancel booking {{ $booking->reference_code }}?">
                @csrf
                <label for="cancel-reason" class="label">Reason</label>
                <input type="text" id="cancel-reason" name="reason" class="input" maxlength="255" required placeholder="e.g. customer called to cancel">
                <button type="submit" class="btn btn-danger w-full">Cancel booking</button>
            </form>
        </details>
    @endif

    {{-- Completed job --}}
    @if ($booking->report && $status === BookingStatus::Completed)
        <section class="card mt-4" aria-labelledby="report-heading">
            <h2 id="report-heading" class="mb-2 text-lg font-extrabold">Job report</h2>
            @include('partials.job-report-summary', ['booking' => $booking])
        </section>
    @endif

    @if ($previousBookings->isNotEmpty())
        <section class="mt-6" aria-labelledby="history-heading">
            <h2 id="history-heading" class="section-title">Past bookings</h2>
            <ul class="list">
                @foreach ($previousBookings as $previous)
                    <li>
                        <a href="{{ route('admin.bookings.show', $previous) }}" class="list-row">
                            <span class="flex-1">
                                <span class="block font-semibold">{{ $previous->serviceType->type_name }} · {{ $previous->effectiveDate()->format('M j, Y') }}</span>
                                <span class="block font-mono text-sm text-slate-600">{{ $previous->reference_code }}</span>
                            </span>
                            <x-status-badge :status="$previous->status" />
                            <x-icon name="chevron-right" class="text-slate-400" />
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    @endif
@endsection
