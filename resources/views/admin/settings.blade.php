@extends('layouts.staff')

@section('title', __('Services, towns and booking days'))

@use('App\Enums\DayLevel')
@use('Carbon\CarbonImmutable')

@section('content')
    <x-back :href="route('menu')" :label="__('More')" class="lg:hidden" />
    <h1 class="text-2xl font-semibold">{{ __('Services, towns and booking days') }}</h1>

    <div class="mt-4">
        <x-error-summary />
    </div>

    {{-- The days customers can book online, and the cut-off for next-day requests --}}
    <section aria-labelledby="booking-days-heading" class="mt-2">
        <h2 id="booking-days-heading" class="mb-2 text-lg font-semibold">{{ __('Booking days') }}</h2>
        <form method="POST" action="{{ route('admin.settings.booking-days.update') }}" class="card space-y-4">
            @csrf
            @method('PUT')
            <fieldset>
                <legend class="label">{{ __('Customers can book') }}</legend>
                <div class="grid grid-cols-7 gap-1.5">
                    @foreach (range(1, 7) as $weekday)
                        @php($dayName = CarbonImmutable::create(2024, 1, $weekday)) {{-- 1 Jan 2024 was a Monday --}}
                        <div>
                            <input type="checkbox" class="peer sr-only" id="open-day-{{ $weekday }}" name="open_days[]" value="{{ $weekday }}"
                                   @checked(in_array($weekday, array_map('intval', (array) old('open_days', $openWeekdays)), true))>
                            <label for="open-day-{{ $weekday }}" class="choice min-h-11 px-0 text-sm">
                                <span aria-hidden="true">{{ $dayName->translatedFormat('D') }}</span><span class="sr-only">{{ $dayName->translatedFormat('l') }}</span>
                            </label>
                        </div>
                    @endforeach
                </div>
                <p class="help">{{ __('Days left unticked do not show on the booking page. Mark single days below.') }}</p>
                <x-field-error name="open_days" />
            </fieldset>
            <div>
                <label for="cutoff_time" class="label">{{ __('Cut-off for next-day requests') }}</label>
                <input type="time" id="cutoff_time" name="cutoff_time" class="input sm:max-w-56" required step="900" value="{{ old('cutoff_time', $cutoffTime) }}">
                <p class="help">{{ __('After this time, customers can no longer ask for the next day.') }}</p>
                <x-field-error name="cutoff_time" />
            </div>
            <button type="submit" class="btn btn-primary w-full sm:w-auto">{{ __('Save booking days') }}</button>
        </form>
    </section>

    {{-- Services --}}
    <section aria-labelledby="services-heading" class="mt-2">
        <h2 id="services-heading" class="mb-2 text-lg font-semibold">{{ __('Services') }}</h2>
        <div class="space-y-3">
            @foreach ($services as $service)
                <form method="POST" action="{{ route('admin.settings.services.update', $service) }}" class="card">
                    @csrf
                    @method('PUT')
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h3 class="flex-1 font-semibold">{{ $service->type_name }}</h3>
                        <span class="badge bg-slate-100 text-slate-700">{{ $service->guideText() }}</span>
                    </div>
                    <div class="mt-3 grid grid-cols-2 gap-3 sm:grid-cols-3">
                        <div>
                            <label for="guide-{{ $service->service_type_id }}" class="label">{{ __('Per day') }}</label>
                            <input type="number" id="guide-{{ $service->service_type_id }}" name="daily_guide" class="input" min="1" max="50" inputmode="numeric"
                                   value="{{ $service->daily_guide }}" placeholder="{{ __('No limit') }}">
                        </div>
                        <div>
                            <label for="unit-{{ $service->service_type_id }}" class="label">{{ __('Counts') }}</label>
                            <x-select id="unit-{{ $service->service_type_id }}" name="guide_unit" class="input">
                                <option value="jobs" @selected($service->guide_unit->value === 'jobs')>{{ __('Houses') }}</option>
                                <option value="units" @selected($service->guide_unit->value === 'units')>{{ __('Units') }}</option>
                            </x-select>
                        </div>
                        <div class="col-span-2 sm:col-span-1">
                            <label for="status-{{ $service->service_type_id }}" class="label">{{ __('Status') }}</label>
                            <x-select id="status-{{ $service->service_type_id }}" name="status" class="input">
                                <option value="active" @selected($service->status->value === 'active')>{{ __('Active') }}</option>
                                <option value="inactive" @selected($service->status->value === 'inactive')>{{ __('Hidden') }}</option>
                            </x-select>
                        </div>
                    </div>
                    <div class="mt-3">
                        <label for="description-{{ $service->service_type_id }}" class="label">{{ __('Short description on the website') }}</label>
                        <textarea id="description-{{ $service->service_type_id }}" name="description" class="input" rows="2" maxlength="160">{{ $service->description }}</textarea>
                    </div>
                    <div class="mt-3 flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-secondary btn-sm">{{ __('Save') }}</button>
                        <a href="{{ route('admin.media.index') }}#service" class="btn btn-soft btn-sm"><x-icon name="image" class="h-5 w-5" /> {{ __('Change photo') }}</a>
                    </div>
                </form>
            @endforeach
        </div>
    </section>

    {{-- Mark a day --}}
    <section id="mark-day" aria-labelledby="day-heading" class="mt-8">
        <h2 id="day-heading" class="mb-2 text-lg font-semibold">{{ __('Mark a day') }}</h2>
        <form method="POST" action="{{ route('admin.settings.days.store') }}" class="card space-y-4">
            @csrf
            <div class="grid gap-3 sm:grid-cols-2">
                <div>
                    <label for="status_date" class="label">{{ __('Date') }}</label>
                    <input type="date" id="status_date" name="status_date" class="input" min="{{ now()->format('Y-m-d') }}" value="{{ old('status_date', request('date')) }}" required>
                </div>
                <div>
                    <label for="service_type_id" class="label">{{ __('Applies to') }}</label>
                    <x-select id="service_type_id" name="service_type_id" class="input">
                        <option value="">{{ __('All services') }}</option>
                        @foreach ($services as $service)
                            <option value="{{ $service->service_type_id }}">{{ __(':service only', ['service' => $service->type_name]) }}</option>
                        @endforeach
                    </x-select>
                </div>
            </div>
            <fieldset>
                <legend class="label">{{ __('Mark as') }}</legend>
                <div class="grid grid-cols-2 gap-2">
                    @foreach ([DayLevel::Closed, DayLevel::Open] as $level)
                        <div>
                            <input type="radio" class="peer sr-only" id="level-{{ $level->value }}" name="status" value="{{ $level->value }}" @checked(old('status', DayLevel::Closed->value) === $level->value) required>
                            <label for="level-{{ $level->value }}" class="choice">{{ $level->markLabel() }}</label>
                        </div>
                    @endforeach
                </div>
                <p class="help">{{ __('Not available: customers cannot pick the day. Available: open on a day the shop normally takes no bookings, or past the daily guide.') }}</p>
            </fieldset>
            <div>
                <label for="note" class="label">{{ __('Note') }} <span class="font-normal text-slate-600">{{ __('(optional, staff only)') }}</span></label>
                <input type="text" id="note" name="note" class="input" maxlength="120" placeholder="{{ __('e.g. long troubleshooting job in Maco') }}" value="{{ old('note') }}">
            </div>
            <button type="submit" class="btn btn-primary w-full">{{ __('Save day') }}</button>
        </form>

        @if ($overrides->isNotEmpty())
            <h3 class="mt-4 mb-2 font-semibold">{{ __('Marked days') }}</h3>
            <ul class="card divide-y divide-slate-200 p-0">
                @foreach ($overrides as $override)
                    <li class="flex items-center justify-between gap-3 px-4 py-3">
                        <div class="text-sm">
                            <span class="font-semibold">{{ $override->status_date->translatedFormat('D, M j') }}</span>
                            · {{ $override->serviceType?->type_name ?? __('All services') }}
                            · <span class="font-semibold">{{ $override->status->markLabel() }}</span>
                            @if ($override->note)
                                <span class="block text-slate-600">{{ $override->note }}</span>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('admin.settings.days.destroy', $override) }}" data-hold="{{ __('Remove this mark?') }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-sm">{{ __('Remove') }}</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
    </section>

    {{-- Areas --}}
    <section aria-labelledby="areas-heading" class="mt-8">
        <h2 id="areas-heading" class="mb-2 text-lg font-semibold">{{ __('Towns') }}</h2>
        <ul class="space-y-2">
            @foreach ($areas as $area)
                <li>
                    <form method="POST" action="{{ route('admin.settings.areas.update', $area) }}" class="card flex flex-wrap items-center gap-3 py-3">
                        @csrf
                        @method('PUT')
                        <span class="min-w-32 flex-1 font-semibold">{{ $area->area_name }}</span>
                        <span class="flex items-center gap-2 text-sm">
                            <input type="hidden" name="servicing_covered" value="0">
                            <input type="checkbox" id="servicing-{{ $area->area_id }}" name="servicing_covered" value="1" class="h-5 w-5 accent-brand-800" @checked($area->servicing_covered)>
                            <label for="servicing-{{ $area->area_id }}">{{ __('Cleaning & repair') }}</label>
                        </span>
                        <label for="area-status-{{ $area->area_id }}" class="sr-only">{{ __('Status of :area', ['area' => $area->area_name]) }}</label>
                        <x-select id="area-status-{{ $area->area_id }}" name="status" class="min-h-10 py-1 text-sm" wrap-class="w-32">
                            <option value="active" @selected($area->status->value === 'active')>{{ __('Active') }}</option>
                            <option value="inactive" @selected($area->status->value === 'inactive')>{{ __('Hidden') }}</option>
                        </x-select>
                        <button type="submit" class="btn btn-secondary btn-sm">{{ __('Save') }}</button>
                    </form>
                </li>
            @endforeach
        </ul>

        <form method="POST" action="{{ route('admin.settings.areas.store') }}" class="card mt-3 flex flex-wrap items-end gap-3">
            @csrf
            <div class="min-w-40 flex-1">
                <label for="area_name" class="label">{{ __('Add an area') }}</label>
                <input type="text" id="area_name" name="area_name" class="input" maxlength="60" required>
            </div>
            <span class="flex items-center gap-2 pb-3 text-sm">
                <input type="checkbox" id="new-servicing" name="servicing_covered" value="1" class="h-5 w-5 accent-brand-800" checked>
                <label for="new-servicing">{{ __('Cleaning & repair') }}</label>
            </span>
            <button type="submit" class="btn btn-secondary">{{ __('Add') }}</button>
        </form>
    </section>
@endsection
