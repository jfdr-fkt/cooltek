@props(['staff', 'selected' => [], 'prefix'])

{{--
    The crew for one job: tick one person or several (they work the job together).
    Each name is a real checkbox (technician_ids[]) drawn as a button with a tick box.
--}}
@php($selected = array_map('intval', (array) $selected))

<div {{ $attributes->class(['flex flex-wrap gap-2']) }}>
    @foreach ($staff as $person)
        <div>
            <input type="checkbox" class="peer sr-only" name="technician_ids[]" value="{{ $person->user_id }}"
                   id="{{ $prefix }}-{{ $person->user_id }}" @checked(in_array($person->user_id, $selected, true))>
            <label for="{{ $prefix }}-{{ $person->user_id }}" class="choice">
                <span class="choice-tick" aria-hidden="true"><x-icon name="check" class="h-3.5 w-3.5" /></span>
                <span>{{ $person->full_name }}@if ($person->role === \App\Enums\UserRole::Admin)<span class="font-normal"> {{ __('(admin)') }}</span>@endif</span>
            </label>
        </div>
    @endforeach
</div>
