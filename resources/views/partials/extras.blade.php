{{-- Optional extras script (config cooltek.extras_script), only when the file exists. Same site, so the CSP allows it. --}}
@php($extrasScript = config('cooltek.extras_script'))
@if ($extrasScript && is_file(public_path($extrasScript)))
    <script src="{{ asset($extrasScript) }}?v={{ filemtime(public_path($extrasScript)) }}" defer></script>
@endif
