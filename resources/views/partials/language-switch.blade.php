{{-- Language button (LanguageController, config cooltek.locales): a small menu that works without JavaScript.
     app.js closes it on a tap outside or Escape. --}}
@php
    $locales = config('cooltek.locales');
    $current = app()->getLocale();
@endphp
<details class="relative shrink-0" data-lang-menu>
    <summary class="lang-btn">
        <x-icon name="language" class="h-5 w-5" />
        <span class="max-[359px]:hidden" aria-hidden="true">{{ ['en' => 'EN', 'ceb' => 'BIS', 'fil' => 'FIL'][$current] ?? strtoupper($current) }}</span>
        <span class="sr-only">{{ __('Language') }}: {{ $locales[$current] ?? $current }}</span>
    </summary>
    <form method="POST" action="{{ route('language.update') }}" class="lang-menu">
        @csrf
        @foreach ($locales as $code => $name)
            <button type="submit" name="locale" value="{{ $code }}" lang="{{ $code }}" class="lang-option" @if ($code === $current) aria-current="true" @endif>
                {{ $name }}
                @if ($code === $current)
                    <x-icon name="check" class="h-5 w-5" />
                @endif
            </button>
        @endforeach
    </form>
</details>
