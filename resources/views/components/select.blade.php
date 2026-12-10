@props(['wrapClass' => ''])

{{--
    A dropdown with its own arrow, set in from the edge; it turns over while the list is open
    (browsers that report an open list: Chrome, Edge, Samsung Internet). Attributes go to <select>.
--}}
<span class="select-wrap {{ $wrapClass }}">
    <select {{ $attributes->class(['input select-input']) }}>{{ $slot }}</select>
    <svg class="select-arrow" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M6 9l6 6 6-6" /></svg>
</span>
