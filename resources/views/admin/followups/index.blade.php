@extends('layouts.staff')

@section('title', __('Follow-up calls'))

@use('App\Enums\FollowupReason')
@use('App\Enums\FollowupStatus')
@use('App\Support\PhoneNumber')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-semibold">{{ __('Follow-up calls') }}</h1>
        </div>
    </div>

    <nav aria-label="{{ __('Follow-up lists') }}" class="seg mt-4" data-current-group="slide">
        <a href="{{ route('admin.followups.index') }}" class="seg-item" @if (! $done) aria-current="page" @endif>
            {{ __('To call') }} <span class="badge bg-amber-100 text-amber-900">{{ $pendingCount }}</span>
        </a>
        <a href="{{ route('admin.followups.index', ['tab' => 'done']) }}" class="seg-item" @if ($done) aria-current="page" @endif>
            {{ __('Done (30 days)') }}
        </a>
    </nav>

    <ul class="stagger mt-4 space-y-2.5">
        @forelse ($calls as $call)
            @php
                $customer = $call->customer();
                $phone = $customer?->contact_number;
                $detail = match ($call->reason) {
                    FollowupReason::YearlyCleaning => $call->unit->label().' · '.__('due :day', ['day' => $call->due_date->translatedFormat('M j, Y')]),
                    FollowupReason::WarrantyEnding => $call->unit->label().' · '.__('warranty ends :day', ['day' => $call->due_date->translatedFormat('M j')]),
                    FollowupReason::WaitlistSlot => __('Waited for :day', ['day' => $call->booking->preferred_date->translatedFormat('D, M j')]).' · '.$call->booking->servicesLabel(),
                };
            @endphp
            <li class="card">
                <div class="flex items-start gap-3">
                    <span class="list-icon"><x-icon :name="$call->reason->icon()" /></span>
                    <div class="min-w-0 flex-1">
                        <p class="flex flex-wrap items-center gap-x-2 gap-y-1">
                            <span class="text-[1.0625rem] leading-snug font-semibold">{{ $customer?->full_name ?? __('Customer') }}</span>
                            <span class="badge bg-slate-100 text-slate-700">{{ $call->reason->label() }}</span>
                        </p>
                        <p class="mt-0.5 text-slate-600">{{ $detail }}</p>
                        @if ($done)
                            <p class="mt-1 text-sm text-slate-600">{{ __(':status by :name', ['status' => $call->status->label(), 'name' => $call->handledBy?->firstName() ?? __('staff')]) }} · {{ $call->handled_at?->translatedFormat('M j, g:i A') }}</p>
                        @endif
                    </div>
                </div>

                @unless ($done)
                    {{-- Phones: Call across the card, then the three answers side by side, all the same size. --}}
                    <div class="mt-3 grid grid-cols-3 gap-2 sm:grid-cols-4">
                        @if ($phone)
                            <a href="tel:{{ $phone }}" class="btn btn-primary btn-sm col-span-3 sm:col-span-1"><x-icon name="phone" class="h-5 w-5" /> {{ __('Call') }}<span class="sr-only"> {{ PhoneNumber::format($phone) }}</span></a>
                        @endif
                        @foreach ([FollowupStatus::Called, FollowupStatus::Booked, FollowupStatus::Skipped] as $status)
                            <form method="POST" action="{{ route('admin.followups.update', $call) }}" @class(['sm:col-span-2' => $loop->first && ! $phone])>
                                @csrf
                                <input type="hidden" name="status" value="{{ $status->value }}">
                                <button type="submit" @class(['btn btn-sm w-full', 'btn-success' => $status === FollowupStatus::Booked, 'btn-secondary' => $status !== FollowupStatus::Booked])>
                                    {{ $status === FollowupStatus::Skipped ? __('Skip') : $status->label() }}
                                </button>
                            </form>
                        @endforeach
                    </div>
                    @if ($call->reason === FollowupReason::WaitlistSlot)
                        <a href="{{ route('admin.bookings.show', $call->booking) }}" class="link mt-3 inline-block text-sm">{{ __('Open the request') }}</a>
                    @endif
                @endunless
            </li>
        @empty
            <li class="card py-8 text-center">
                <p class="font-medium">{{ $done ? __('No calls handled in the last 30 days') : __('Nobody to call right now') }}</p>
                <p class="text-slate-600">{{ $done ? __('Handled calls show here.') : __('Cleanings due, warranties ending and waiting-list days with room appear here.') }}</p>
            </li>
        @endforelse
    </ul>
@endsection
