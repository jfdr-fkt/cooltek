@if ($errors->any())
    <div role="alert" tabindex="-1" class="rise mb-5 rounded-2xl bg-rose-50 p-4 text-rose-900 ring-1 ring-rose-300">
        <p class="flex items-center gap-2 font-semibold"><x-icon name="alert" class="text-rose-700" /> {{ trans_choice('Please fix this:|Please fix these:', $errors->count()) }}</p>
        <ul class="mt-1 list-disc pl-10">
            @foreach ($errors->all() as $message)
                <li>{{ $message }}</li>
            @endforeach
        </ul>
    </div>
@endif
