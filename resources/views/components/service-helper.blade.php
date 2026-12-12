@props(['services'])

{{--
    "Not sure what you need?" on the booking page: two quick questions lead to a suggested service,
    and its button ticks that service in the list above (app.js). Built from nested <details>, so the
    questions work without JavaScript too; the answers of one question close each other (name).
    Only suggests services the shop offers right now (ServiceType::kind()).
--}}
@php
    $byKind = $services->keyBy(fn (App\Models\ServiceType $service): string => $service->kind());
    $problems = [
        ['answer' => __('Weak cooling, a bad smell or dust from the vents'), 'kind' => 'cleaning',
            'why' => __('These usually come from a dirty filter and coil. A cleaning fixes most of them.')],
        ['answer' => __('Water dripping inside the room'), 'kind' => 'cleaning',
            'why' => __('This usually means a blocked drain. Our cleaning includes flushing it.')],
        ['answer' => __('Not cooling at all, or it will not turn on'), 'kind' => 'repair',
            'why' => __('Something inside needs checking. The technician finds the fault and fixes it on site.')],
        ['answer' => __('Loud noise, ice on the pipes or a blinking light'), 'kind' => 'repair',
            'why' => __('These are signs of a fault. The technician finds it and fixes it on site.')],
    ];
@endphp

<details id="not-sure" {{ $attributes->class(['helper group/helper']) }} data-service-helper>
    <summary class="helper-toggle">
        <span class="option-icon h-9 w-9 bg-cool-100 text-cool-600"><x-icon name="help" class="h-5 w-5" /></span>
        <span class="min-w-0 flex-1">
            <span class="block font-semibold">{{ __('Not sure what you need?') }}</span>
            <span class="block text-sm text-slate-600">{{ __('Answer two quick questions.') }}</span>
        </span>
        <x-icon name="chevron-right" class="h-5 w-5 text-slate-500 transition-transform duration-300 ease-soft group-open/helper:rotate-90" />
    </summary>

    <div class="helper-body">
        <p class="font-semibold">{{ __('What is going on with your aircon?') }}</p>
        <div class="mt-2 space-y-2">
            <details name="helper-what">
                <summary class="helper-answer">{{ __('It works, it just needs care') }}</summary>
                @include('partials.service-helper-result', ['service' => $byKind->get('cleaning'), 'why' => __('A cleaning once or twice a year keeps it cold and saves power.')])
            </details>

            <details name="helper-what">
                <summary class="helper-answer">{{ __('Something is wrong with it') }}</summary>
                <div class="helper-next">
                    <p class="font-semibold">{{ __('What do you notice?') }}</p>
                    <div class="mt-2 space-y-2">
                        @foreach ($problems as $problem)
                            <details name="helper-problem">
                                <summary class="helper-answer">{{ $problem['answer'] }}</summary>
                                @include('partials.service-helper-result', ['service' => $byKind->get($problem['kind']), 'why' => $problem['why']])
                            </details>
                        @endforeach
                    </div>
                </div>
            </details>

            <details name="helper-what">
                <summary class="helper-answer">{{ __('It is new and needs installing') }}</summary>
                @include('partials.service-helper-result', ['service' => $byKind->get('installation'), 'why' => __('We install anywhere, even outside our towns.')])
            </details>
        </div>
    </div>
</details>
