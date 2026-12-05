@extends('layouts.public')

@section('title', 'Booking '.$booking->reference_code)

@use('App\Enums\BookingStatus')

@section('content')
    @php
        $status = $booking->status;
        $step = $status->progressStep();
        $steps = [1 => 'Received', 2 => 'Confirmed', 3 => 'Working', 4 => 'Done'];
        $stopped = in_array($status, [BookingStatus::Cancelled, BookingStatus::Declined], true);
        $when = $booking->scheduled_date && ! $stopped
            ? $booking->scheduled_date->format('l, F j').($booking->scheduled_time ? ' · '.$booking->timeLabel() : '')
            : $booking->preferred_date->format('l, F j');
    @endphp

    <div class="flex items-center justify-between gap-3">
        <h1 class="font-mono text-2xl font-extrabold">{{ $booking->reference_code }}</h1>
        <x-status-badge :status="$status" class="text-sm" />
    </div>

    <div @class(['card mt-4 flex items-start gap-3', 'bg-slate-50' => $stopped])>
        <span @class(['flex h-12 w-12 shrink-0 items-center justify-center rounded-full', 'bg-slate-200 text-slate-600' => $stopped, 'bg-emerald-100 text-emerald-700' => $status === BookingStatus::Completed, 'bg-brand-50 text-brand-700' => ! $stopped && $status !== BookingStatus::Completed])>
            <x-icon :name="$stopped ? 'ban' : ($status === BookingStatus::Completed ? 'check' : ($status === BookingStatus::Waitlisted ? 'hourglass' : 'clock'))" class="h-7 w-7" />
        </span>
        <p class="text-lg font-semibold">{{ $status->customerMessage() }}</p>
    </div>

    @if ($step)
        <ol class="mt-5 flex items-start" aria-label="Progress">
            @foreach ($steps as $number => $label)
                <li class="relative flex flex-1 flex-col items-center text-center" @if ($number === $step) aria-current="step" @endif>
                    @unless ($loop->first)
                        <span aria-hidden="true" @class(['absolute top-4.5 right-1/2 h-1 w-full -translate-y-1/2', 'bg-brand-600' => $number <= $step, 'bg-slate-300' => $number > $step])></span>
                    @endunless
                    <span @class([
                        'relative z-10 flex h-9 w-9 items-center justify-center rounded-full font-bold',
                        'bg-brand-700 text-white' => $number <= $step,
                        'bg-white text-slate-500 ring-2 ring-slate-300' => $number > $step,
                    ])>
                        @if ($number < $step)
                            <x-icon name="check" class="h-5 w-5" />
                        @else
                            {{ $number }}
                        @endif
                    </span>
                    <span @class(['mt-1.5 text-sm font-semibold', 'text-slate-900' => $number <= $step, 'text-slate-500' => $number > $step])>{{ $label }}</span>
                    <span class="sr-only">{{ $number < $step ? '(done)' : ($number === $step ? '(now)' : '(not yet)') }}</span>
                </li>
            @endforeach
        </ol>
    @endif

    <div class="card mt-5">
        <ul class="space-y-3">
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon name="calendar" /></span>
                <span class="font-semibold">{{ $when }}</span>
            </li>
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon :name="$booking->serviceType->icon()" /></span>
                <span class="font-semibold">{{ $booking->serviceType->type_name }} · {{ $booking->units_count }} {{ Str::plural('unit', $booking->units_count) }}</span>
            </li>
            <li class="flex items-center gap-3">
                <span class="list-icon"><x-icon name="map-pin" /></span>
                <span class="font-semibold">{{ $booking->area->area_name }}</span>
            </li>
            @if ($booking->technicians->isNotEmpty() && ! $status->isFinal())
                <li class="flex items-center gap-3">
                    <span class="list-icon"><x-icon name="user" /></span>
                    <span class="font-semibold">Technician: {{ $booking->technicians->map->firstName()->join(', ') }}</span>
                </li>
            @endif
        </ul>
    </div>

    @if ($status->customerCanCancel())
        <details class="card mt-4 group">
            <summary class="flex cursor-pointer list-none items-center justify-between font-bold text-rose-800">
                Cancel this booking
                <x-icon name="chevron-right" class="transition group-open:rotate-90" />
            </summary>
            <form method="POST" action="{{ route('track.cancel') }}" class="mt-4 space-y-4"
                  data-confirm="Cancel booking {{ $booking->reference_code }}?">
                @csrf
                <div>
                    <label for="reason" class="label">Why? <span class="font-normal text-slate-600">(optional)</span></label>
                    <select id="reason" name="reason" class="input">
                        <option value="">Prefer not to say</option>
                        <option value="schedule_changed">My schedule changed</option>
                        <option value="not_needed">I don't need it anymore</option>
                        <option value="found_other">I found another option</option>
                        <option value="other">Other reason</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-danger w-full">Yes, cancel (free)</button>
            </form>
        </details>
    @endif

    <form method="POST" action="{{ route('track.forget') }}" class="mt-5">
        @csrf
        <button type="submit" class="btn btn-secondary w-full"><x-icon name="logout" /> Done, remove from this phone</button>
    </form>
@endsection
