@extends('layouts.public')

@section('title', __('Book a service'))

@use('App\Enums\DayLevel')
@use('App\Support\BookingWindow')
@use('Carbon\CarbonImmutable')

@section('content')
    @if ($services->isEmpty())
        <div class="card text-center">
            <p class="text-lg font-semibold">{{ __('Online booking is closed right now.') }}</p>
            <p class="mt-1">{{ __('Please call the shop.') }}</p>
        </div>
    @else
        @php
            // Each day is as limited as the most limited service picked; with none picked yet, a day
            // shows unless no service takes it. Days that are not available are left out of sight.
            // app.js redoes this on every tick.
            $levelOn = fn (int $id, string $date): DayLevel => DayLevel::from(collect($calendar[$id] ?? [])->firstWhere('date', $date)['level'] ?? 'open');
            $days = array_map(fn (string $date): array => [
                'date' => $date,
                'level' => $selectedServices !== []
                    ? DayLevel::worst(...array_map(fn (int $id): DayLevel => $levelOn($id, $date), $selectedServices))
                    : (collect(array_keys($calendar))->every(fn (int $id): bool => $levelOn($id, $date) === DayLevel::Closed) ? DayLevel::Closed : DayLevel::Open),
            ], array_column(reset($calendar), 'date'));
            $months = collect($days)->groupBy(fn (array $day): string => substr($day['date'], 0, 7));

            // The wizard opens on the first step with an error after a failed send, else on step 1
            // (app.js decides the same). Drawn that way from the start, so nothing moves on load.
            $stepFields = [
                ['services', 'services.*', 'units', 'units.*', 'area_id'],
                ['preferred_date'],
                ['full_name', 'contact_number', 'barangay_id', 'service_address', 'pin_lat', 'pin_lng', 'problem_description', 'consent', 'form'],
            ];
            $startStep = collect($stepFields)->search(fn (array $fields): bool => $errors->hasAny($fields)) ?: 0;
        @endphp

        <h1 class="text-[1.75rem] leading-tight font-semibold">{{ __('Book a service') }}</h1>
        <p class="mt-1 text-slate-600">{{ __('Pay after the job · Free to cancel · No account needed') }}</p>

        {{-- Opened from an aircon's QR sticker. Shown the same whether or not the number typed later is the owner's. --}}
        @if ($scannedUnit)
            <div class="mt-4 flex items-center gap-3 rounded-2xl bg-brand-50 p-3 ring-1 ring-brand-200">
                <x-icon name="aircon" class="h-6 w-6 shrink-0 text-brand-700" />
                <p class="min-w-0 flex-1 leading-tight">
                    <span class="block text-sm text-slate-600">{{ __('Booking for') }}</span>
                    <span class="block font-semibold break-words">{{ $scannedUnit->label() }}</span>
                </p>
                <form method="POST" action="{{ route('stickers.forget') }}" class="shrink-0">
                    @csrf
                    <button type="submit" class="min-h-11 px-1 text-sm font-medium text-brand-700 underline">{{ __('Not this aircon') }}</button>
                </form>
            </div>
        @endif

        {{-- Progress (only shown when the wizard runs) --}}
        <div class="js-only mt-5">
            <p class="mb-2 text-sm font-medium text-slate-600" data-step-counter aria-live="polite">{{ __('Step :step of :total', ['step' => $startStep + 1, 'total' => 3]) }}</p>
            <div class="progress"><span data-progress class="{{ ['w-1/3', 'w-2/3', 'w-full'][$startStep] }}"></span></div>
        </div>

        <div class="mt-5">
            <x-error-summary />
        </div>

        {{-- The clip keeps sliding steps from widening the page; the 8px margin around it leaves room for rings and focus outlines. --}}
        <form id="booking-form" method="POST" action="{{ route('booking.store') }}" class="-mx-2 overflow-x-clip px-2" data-wizard>
            @csrf
            <x-bot-trap />

            {{-- STEP 1: What --}}
            <section data-step @class(['space-y-7', 'is-active' => $startStep === 0]) aria-labelledby="step-what">
                <h2 id="step-what" tabindex="-1" class="text-xl font-semibold outline-none">{{ __('What do you need?') }}</h2>

                <fieldset>
                    <legend class="mb-3 text-slate-600">{{ __('Tick everything you need. One visit can do several.') }}</legend>
                    <x-service-picker :services="$services" :selected="$selectedServices" />
                    <x-service-helper :services="$services" class="mt-3" />
                </fieldset>

                <fieldset>
                    <legend class="label">{{ __('Your town') }}</legend>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach ($areas as $area)
                            <div>
                                <input type="radio" class="peer sr-only" name="area_id" id="area-{{ $area->area_id }}" value="{{ $area->area_id }}"
                                       data-name="{{ $area->area_name }}" data-locality="{{ $area->locality }}" data-servicing="{{ $area->servicing_covered ? '1' : '0' }}"
                                       @checked((int) old('area_id') === $area->area_id) required>
                                <label for="area-{{ $area->area_id }}" class="choice h-full">{{ $area->area_name }}</label>
                            </div>
                        @endforeach
                    </div>
                    <p id="area-hint" class="mt-3 flex items-start gap-2 rounded-xl bg-amber-50 p-3 font-medium text-amber-950 ring-1 ring-amber-200" hidden>
                        <x-icon name="info" class="shrink-0 text-amber-700" />
                        {{ __('Outside our towns we only do installation.') }}
                    </p>
                    <x-field-error name="area_id" />
                </fieldset>

                <button type="button" class="btn btn-primary btn-lg js-only w-full" data-next>
                    {{ __('Next: pick a day') }} <x-icon name="arrow-right" />
                </button>
            </section>

            {{-- STEP 2: When --}}
            <section data-step @class(['mt-10 space-y-4', 'is-active' => $startStep === 1]) aria-labelledby="step-when">
                <h2 id="step-when" tabindex="-1" class="text-xl font-semibold outline-none">{{ __('Pick a day') }}</h2>

                <p class="text-slate-600">{{ __('Pick the day that suits you. We call or text to set the time.') }}</p>
                <p class="flex items-start gap-2 text-sm text-slate-600">
                    <x-icon name="clock" class="h-5 w-5 shrink-0 text-slate-500" />
                    <span>
                        {{ __('We take bookings :days, up to :period ahead. Requests for the next day close at :time', ['days' => BookingWindow::openDaysLabel(), 'period' => BookingWindow::aheadLabel(), 'time' => BookingWindow::cutoffLabel()]) }}{{ $pastCutoff ? __(', so tomorrow is no longer offered') : '' }}.
                    </span>
                </p>

                {{-- Only a full day is marked; the others are plain. --}}
                <p class="flex items-center gap-1.5 text-sm text-slate-700"><span class="legend-dot bg-rose-600"></span> {{ __('Full: your request goes on the waiting list') }}</p>

                <fieldset>
                    <legend class="sr-only">{{ __('Day') }}</legend>
                    <div class="grid grid-cols-4 gap-2 sm:grid-cols-7" data-day-grid>
                        @foreach ($months as $monthDays)
                            <p class="col-span-full pt-2 font-medium text-slate-700" aria-hidden="true" data-month
                               @if (collect($monthDays)->every(fn (array $day): bool => $day['level'] === DayLevel::Closed)) hidden @endif>{{ CarbonImmutable::parse($monthDays->first()['date'])->translatedFormat('F') }}</p>
                            @foreach ($monthDays as $day)
                                @php($date = CarbonImmutable::parse($day['date']))
                                @php($closed = $day['level'] === DayLevel::Closed)
                                <div @if ($closed) hidden @endif>
                                    <input type="radio" class="peer sr-only" name="preferred_date"
                                           id="day-{{ $day['date'] }}" value="{{ $day['date'] }}"
                                           data-long="{{ $date->translatedFormat('D, M j') }}"
                                           @checked(! $closed && old('preferred_date') === $day['date'])
                                           @disabled($closed) required>
                                    <label for="day-{{ $day['date'] }}" class="day" data-level="{{ $day['level']->value }}">
                                        <span class="text-xs font-medium">{{ $date->translatedFormat('D') }}<span class="sr-only"> {{ $date->translatedFormat('F') }}</span></span>
                                        <span class="text-2xl leading-tight font-semibold">{{ $date->format('j') }}</span>
                                        <span class="day-level">{{ $day['level']->shortLabel() }}</span>
                                    </label>
                                </div>
                            @endforeach
                        @endforeach
                    </div>
                    <p class="rounded-xl bg-slate-50 p-3 text-center text-slate-700 ring-1 ring-line" data-no-days @if ($days === [] || collect($days)->contains(fn (array $day): bool => $day['level'] !== DayLevel::Closed)) hidden @endif>
                        {{ __('No open days in the next :period for what you picked. Please call the shop.', ['period' => BookingWindow::aheadLabel()]) }}
                    </p>
                </fieldset>
                <p id="day-status" class="rounded-xl bg-slate-50 p-3 text-center font-medium ring-1 ring-line" aria-live="polite" hidden></p>
                <x-field-error name="preferred_date" />

                <div class="flex gap-2">
                    <button type="button" class="btn btn-secondary btn-lg js-only flex-1" data-back><x-icon name="chevron-left" /> {{ __('Back') }}</button>
                    <button type="button" class="btn btn-primary btn-lg js-only flex-[2]" data-next>{{ __('Next') }} <x-icon name="arrow-right" /></button>
                </div>
            </section>

            {{-- STEP 3: Who and where --}}
            <section data-step @class(['mt-10 space-y-5', 'is-active' => $startStep === 2]) aria-labelledby="step-who">
                <h2 id="step-who" tabindex="-1" class="text-xl font-semibold outline-none">{{ __('Your details') }}</h2>

                <div class="js-only divide-y divide-line rounded-2xl bg-slate-50 px-4 ring-1 ring-line">
                    <button type="button" class="flex w-full items-center gap-3 py-3 text-left" data-goto="0">
                        <span class="min-w-0 flex-1"><span data-summary="services"></span> · <span data-summary="area"></span></span>
                        <span class="shrink-0 text-sm font-medium text-brand-700 underline">{{ __('Change') }}</span>
                    </button>
                    <button type="button" class="flex w-full items-center gap-3 py-3 text-left" data-goto="1">
                        <span class="min-w-0 flex-1" data-summary="day"></span>
                        <span class="shrink-0 text-sm font-medium text-brand-700 underline">{{ __('Change') }}</span>
                    </button>
                </div>

                <div>
                    <label for="full_name" class="label">{{ __('Your name') }}</label>
                    <input type="text" id="full_name" name="full_name" class="input" autocomplete="name" maxlength="100"
                           placeholder="{{ __('Juan Dela Cruz') }}" value="{{ old('full_name') }}" required
                           @error('full_name') aria-invalid="true" aria-describedby="full_name-error" @enderror>
                    <x-field-error name="full_name" />
                </div>

                <div>
                    <label for="contact_number" class="label">{{ __('Mobile number') }}</label>
                    <input type="tel" id="contact_number" name="contact_number" class="input" autocomplete="tel" inputmode="tel"
                           placeholder="0917 123 4567" maxlength="16" value="{{ old('contact_number') }}" required
                           @error('contact_number') aria-invalid="true" aria-describedby="contact_number-error" @enderror>
                    <x-field-error name="contact_number" />
                </div>

                <x-barangay-select :areas="$areas" />

                <x-address-field :areas="$areas" autocomplete="street-address" />

                <x-location-pin :areas="$areas" />

                <div>
                    <label for="problem_description" class="label">{{ __('Problem') }} <span class="font-normal text-slate-600">{{ __('(optional)') }}</span></label>
                    <textarea id="problem_description" name="problem_description" class="input" rows="2" maxlength="1000"
                              placeholder="{{ __('e.g. not cooling, leaking water') }}">{{ old('problem_description') }}</textarea>
                    <x-field-error name="problem_description" />
                </div>

                <div>
                    <div class="flex items-start gap-3">
                        <input type="checkbox" id="consent" name="consent" value="1" class="check" required
                               @checked(old('consent')) @error('consent') aria-invalid="true" aria-describedby="consent-error" @enderror>
                        <label for="consent" class="text-slate-700">
                            {{ __('I am 18 or older and agree to the') }}
                            <a class="link" href="{{ route('legal.terms') }}" target="_blank" rel="noopener">{{ __('Terms') }}<span class="sr-only"> {{ __('(opens in a new tab)') }}</span></a>
                            {{ __('and') }}
                            <a class="link" href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">{{ __('Privacy Policy') }}<span class="sr-only"> {{ __('(opens in a new tab)') }}</span></a>{{ __('. My details are used only for this booking.') }}
                        </label>
                    </div>
                    <x-field-error name="consent" />
                </div>

                <x-field-error name="form" />

                <div class="flex gap-2">
                    <button type="button" class="btn btn-secondary btn-lg js-only flex-1" data-back><x-icon name="chevron-left" /> {{ __('Back') }}</button>
                    <button type="submit" class="btn btn-primary btn-lg flex-[2]">
                        {{ __('Send request') }} <x-icon name="arrow-right" />
                    </button>
                </div>
            </section>
        </form>

        <script type="application/json" id="availability-data">@json($calendar)</script>
    @endif
@endsection
