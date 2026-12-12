@props(['href', 'label' => __('Back')])

<a href="{{ $href }}" {{ $attributes->class(['-ml-2 mb-2 inline-flex min-h-11 items-center gap-1 rounded-lg pr-3 pl-1 font-semibold text-brand-700 hover:bg-brand-50']) }}>
    <x-icon name="chevron-left" /> {{ $label }}
</a>
