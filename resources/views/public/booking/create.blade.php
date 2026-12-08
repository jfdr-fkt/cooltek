@extends('layouts.public')

@section('title', 'Book a service')

@use('App\Enums\GuideUnit')
@use('Carbon\CarbonImmutable')

@section('content')
    @if ($services->isEmpty())
        <div class="card text-center">
            <p class="text-lg font-semibold">Online booking is closed right now.</p>
            <p class="mt-1">Please call the shop.</p>
        </div>
    @else
        @php
            $days = $calendar[$selectedService] ?? reset($calendar);
            $unitsLabels = $services->mapWithKeys(fn ($s) => [
                $s->service_type_id => $s->guide_unit === GuideUnit::Units ? 'How many units to install?' : 'How many aircon units?',
            ]);

            // The wizard opens on the first step with an error after a failed send, else on step 1
            // (app.js decides the same). Drawn that way from the start, so nothing moves on load.
            $stepFields = [
                ['service_type_id', 'units_count', 'area_id'],
                ['preferred_date'],
                ['full_name', 'contact_number', 'service_address', 'problem_description', 'consent', 'form'],
            ];
            $startStep = collect($stepFields)->search(fn (array $fields): bool => $errors->hasAny($fields)) ?: 0;
        @endphp

        <h1 class="text-[1.75rem] leading-tight font-semibold">Book a service</h1>
        <p class="mt-1 text-slate-600">Pay&nbsp;after&nbsp;the&nbsp;job · Free&nbsp;to&nbsp;cancel · No&nbsp;account&nbsp;needed</p>

        {{-- Progress (only shown when the wizard runs) --}}
        <div class="js-only mt-5">
            <p class="mb-2 text-sm font-medium text-slate-600" data-step-counter aria-live="polite">Step {{ $startStep + 1 }} of 3</p>
            <div class="progress"><span data-progress class="{{ ['w-1/3', 'w-2/3', 'w-full'][$startStep] }}"></span></div>
        </div>

        <div class="mt-5">
            <x-error-summary />
        </div>

        <form id="booking-form" method="POST" action="{{ route('booking.store') }}" class="overflow-x-clip" data-wizard>
            @csrf
            <x-bot-trap />

            {{-- STEP 1: What --}}
            <section data-step @class(['space-y-7', 'is-active' => $startStep === 0]) aria-labelledby="step-what">
                <h2 id="step-what" tabindex="-1" class="text-xl font-semibold outline-none">What do you need?</h2>

                <fieldset>
                    <legend class="sr-only">Service</legend>
                    <div class="space-y-2.5">
                        @foreach ($services as $service)
                            <div>
                                <input type="radio" class="peer sr-only" name="service_type_id"
                                       id="service-{{ $service->service_type_id }}"
                                       value="{{ $service->service_type_id }}"
                                       data-name="{{ $service->type_name }}"
                                       data-units-label="{{ $unitsLabels[$service->service_type_id] }}"
                                       data-install="{{ $service->isInstallation() ? '1' : '0' }}"
                                       @checked($selectedService === $service->service_type_id) required>
                                <label for="service-{{ $service->service_type_id }}" class="option">
                                    <span class="option-icon"><x-icon :name="$service->icon()" /></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block font-semibold">{{ $service->type_name }}</span>
                                        @if ($service->description)
                                            <span class="block text-sm text-slate-600">{{ $service->description }}</span>
                                        @endif
                                    </span>
                                    <span class="option-mark" aria-hidden="true"><x-icon name="check" class="h-4 w-4" /></span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                    <x-field-error name="service_type_id" />
                </fieldset>

                <div>
                    <label for="units_count" class="label" id="units-label">{{ $unitsLabels[$selectedService] ?? 'How many units?' }}</label>
                    <div class="stepper" data-stepper>
                        <button type="button" class="stepper-btn js-only" data-step-by="-1" aria-label="One less">
                            <x-icon name="minus" />
                        </button>
                        <input type="number" id="units_count" name="units_count" class="input w-24 text-center text-xl font-semibold" inputmode="numeric"
                               min="1" max="{{ config('cooltek.booking.max_units') }}" value="{{ old('units_count', 1) }}" required
                               @error('units_count') aria-invalid="true" aria-describedby="units_count-error" @enderror>
                        <button type="button" class="stepper-btn js-only" data-step-by="1" aria-label="One more">
                            <x-icon name="plus" />
                        </button>
                    </div>
                    <x-field-error name="units_count" />
                </div>

                <fieldset>
                    <legend class="label">Your town</legend>
                    <div class="grid grid-cols-2 gap-2">
                        @foreach ($areas as $area)
                            <div>
                                <input type="radio" class="peer sr-only" name="area_id" id="area-{{ $area->area_id }}" value="{{ $area->area_id }}"
                                       data-name="{{ $area->area_name }}" data-servicing="{{ $area->servicing_covered ? '1' : '0' }}"
                                       @checked((int) old('area_id') === $area->area_id) required>
                                <label for="area-{{ $area->area_id }}" class="choice h-full">{{ $area->area_name }}</label>
                            </div>
                        @endforeach
                    </div>
                    <p id="area-hint" class="mt-3 flex items-start gap-2 rounded-xl bg-amber-50 p-3 font-medium text-amber-950 ring-1 ring-amber-200" hidden>
                        <x-icon name="info" class="shrink-0 text-amber-700" />
                        Outside our towns we only do installation.
                    </p>
                    <x-field-error name="area_id" />
                </fieldset>

                <button type="button" class="btn btn-primary btn-lg js-only w-full" data-next>
                    Next: pick a day <x-icon name="arrow-right" />
                </button>
            </section>

            {{-- STEP 2: When --}}
            <section data-step @class(['mt-10 space-y-4', 'is-active' => $startStep === 1]) aria-labelledby="step-when">
                <h2 id="step-when" tabindex="-1" class="text-xl font-semibold outline-none">Pick a day</h2>

                <p class="text-slate-600">Pick the day that suits you. We call or text to set the time.</p>

                {{-- Only days that need a warning are marked; the others are plain. --}}
                <ul class="flex flex-wrap gap-x-4 gap-y-1 text-sm text-slate-700" aria-label="Marks">
                    <li class="flex items-center gap-1.5"><span class="legend-dot bg-amber-600"></span> Getting busy</li>
                    <li class="flex items-center gap-1.5"><span class="legend-dot bg-rose-600"></span> Full (waiting list)</li>
                </ul>

                <fieldset>
                    <legend class="sr-only">Day</legend>
                    <div class="grid grid-cols-4 gap-2 sm:grid-cols-7">
                        @foreach ($days as $day)
                            @php($date = CarbonImmutable::parse($day['date']))
                            @if ($loop->first || $date->day === 1)
                                <p class="col-span-full pt-2 font-medium text-slate-700" aria-hidden="true">{{ $date->format('F') }}</p>
                            @endif
                            <div>
                                <input type="radio" class="peer sr-only" name="preferred_date"
                                       id="day-{{ $day['date'] }}" value="{{ $day['date'] }}"
                                       data-long="{{ $date->format('D, M j') }}"
                                       @checked(old('preferred_date') === $day['date'])
                                       @disabled($day['level'] === 'closed') required>
                                <label for="day-{{ $day['date'] }}" class="day" data-level="{{ $day['level'] }}">
                                    <span class="text-xs font-medium">{{ $date->format('D') }}<span class="sr-only"> {{ $date->format('F') }}</span></span>
                                    <span class="text-2xl leading-tight font-semibold">{{ $date->format('j') }}</span>
                                    <span class="day-level">@if ($day['level'] !== 'open'){{ \App\Enums\DayLevel::from($day['level'])->shortLabel() }}@endif</span>
                                </label>
                            </div>
                        @endforeach
                    </div>
                </fieldset>
                <p id="day-status" class="rounded-xl bg-slate-50 p-3 text-center font-medium ring-1 ring-line" aria-live="polite" hidden></p>
                <x-field-error name="preferred_date" />

                <div class="flex gap-2">
                    <button type="button" class="btn btn-secondary btn-lg js-only flex-1" data-back><x-icon name="chevron-left" /> Back</button>
                    <button type="button" class="btn btn-primary btn-lg js-only flex-[2]" data-next>Next <x-icon name="arrow-right" /></button>
                </div>
            </section>

            {{-- STEP 3: Who and where --}}
            <section data-step @class(['mt-10 space-y-5', 'is-active' => $startStep === 2]) aria-labelledby="step-who">
                <h2 id="step-who" tabindex="-1" class="text-xl font-semibold outline-none">Your details</h2>

                <div class="js-only divide-y divide-line rounded-2xl bg-slate-50 px-4 ring-1 ring-line">
                    <button type="button" class="flex w-full items-center gap-3 py-3 text-left" data-goto="0">
                        <span class="min-w-0 flex-1"><span data-summary="service"></span> · <span data-summary="units"></span> · <span data-summary="area"></span></span>
                        <span class="shrink-0 text-sm font-medium text-brand-700 underline">Change</span>
                    </button>
                    <button type="button" class="flex w-full items-center gap-3 py-3 text-left" data-goto="1">
                        <span class="min-w-0 flex-1" data-summary="day"></span>
                        <span class="shrink-0 text-sm font-medium text-brand-700 underline">Change</span>
                    </button>
                </div>

                <div>
                    <label for="full_name" class="label">Your name</label>
                    <input type="text" id="full_name" name="full_name" class="input" autocomplete="name" maxlength="100"
                           placeholder="Juan Dela Cruz" value="{{ old('full_name') }}" required
                           @error('full_name') aria-invalid="true" aria-describedby="full_name-error" @enderror>
                    <x-field-error name="full_name" />
                </div>

                <div>
                    <label for="contact_number" class="label">Mobile number</label>
                    <input type="tel" id="contact_number" name="contact_number" class="input" autocomplete="tel" inputmode="tel"
                           placeholder="0917 123 4567" maxlength="16" value="{{ old('contact_number') }}" required
                           @error('contact_number') aria-invalid="true" aria-describedby="contact_number-error" @enderror>
                    <x-field-error name="contact_number" />
                </div>

                <div>
                    <label for="service_address" class="label">Address</label>
                    <textarea id="service_address" name="service_address" class="input" rows="2" autocomplete="street-address" maxlength="255" required
                              placeholder="House no., street or purok, barangay, landmark"
                              @error('service_address') aria-invalid="true" aria-describedby="service_address-error" @enderror>{{ old('service_address') }}</textarea>
                    <x-field-error name="service_address" />
                </div>

                <div>
                    <label for="problem_description" class="label">Problem <span class="font-normal text-slate-600">(optional)</span></label>
                    <textarea id="problem_description" name="problem_description" class="input" rows="2" maxlength="1000"
                              placeholder="e.g. not cooling, leaking water">{{ old('problem_description') }}</textarea>
                    <x-field-error name="problem_description" />
                </div>

                <div>
                    <div class="flex items-start gap-3">
                        <input type="checkbox" id="consent" name="consent" value="1" class="check" required
                               @checked(old('consent')) @error('consent') aria-invalid="true" aria-describedby="consent-error" @enderror>
                        <label for="consent" class="text-slate-700">
                            I am 18 or older and agree to the
                            <a class="link" href="{{ route('legal.terms') }}" target="_blank" rel="noopener">Terms<span class="sr-only"> (opens in a new tab)</span></a>
                            and
                            <a class="link" href="{{ route('legal.privacy') }}" target="_blank" rel="noopener">Privacy Policy<span class="sr-only"> (opens in a new tab)</span></a>.
                            My details are used only for this booking.
                        </label>
                    </div>
                    <x-field-error name="consent" />
                </div>

                <x-field-error name="form" />

                <div class="flex gap-2">
                    <button type="button" class="btn btn-secondary btn-lg js-only flex-1" data-back><x-icon name="chevron-left" /> Back</button>
                    <button type="submit" class="btn btn-primary btn-lg flex-[2]">
                        Send request <x-icon name="arrow-right" />
                    </button>
                </div>
            </section>
        </form>

        <script type="application/json" id="availability-data">@json($calendar)</script>
    @endif
@endsection
