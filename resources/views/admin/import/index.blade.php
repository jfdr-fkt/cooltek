@extends('layouts.staff')

@section('title', __('Import records'))
@section('wide', true)

@use('App\Support\PhoneNumber')

@section('content')
    <h1 class="text-2xl font-semibold">{{ __('Import old customer records') }}</h1>

    <x-error-summary class="mt-4" />

    @if (! $preview)
        <div class="mt-4 grid grid-cols-1 gap-4 lg:grid-cols-[minmax(0,1fr)_minmax(0,1.4fr)]">
            <section class="card" aria-labelledby="upload-heading">
                <h2 id="upload-heading" class="font-semibold">{{ __('1. Fill in the template') }}</h2>
                <p class="mt-1 text-slate-600">{{ __('One row per aircon.') }}</p>
                <a href="{{ route('admin.import.template') }}" class="btn btn-secondary mt-3 w-full" download><x-icon name="download" /> {{ __('Download the template (CSV)') }}</a>

                <h2 class="mt-6 font-semibold">{{ __('2. Upload it') }}</h2>
                <form method="POST" action="{{ route('admin.import.upload') }}" enctype="multipart/form-data" class="mt-2 space-y-3">
                    @csrf
                    <label for="file" class="label">{{ __('CSV file') }} <span class="font-normal text-slate-600">{{ __('(up to :rows rows, 1 MB)', ['rows' => $maxRows]) }}</span></label>
                    <input type="file" id="file" name="file" accept=".csv,text/csv" required class="input py-2.5">
                    <x-field-error name="file" />
                    <button type="submit" class="btn btn-primary w-full"><x-icon name="upload" /> {{ __('Check the file') }}</button>
                </form>
            </section>

            <section class="card" aria-labelledby="columns-heading">
                <h2 id="columns-heading" class="font-semibold">{{ __('What each column needs') }}</h2>
                <div class="mt-2 overflow-x-auto">
                    <table class="w-full min-w-[30rem] text-left text-sm">
                        <thead><tr class="border-b border-line text-slate-600"><th class="py-1.5 pr-3 font-medium">{{ __('Column') }}</th><th class="py-1.5 font-medium">{{ __('Rule') }}</th></tr></thead>
                        <tbody class="[&_td]:py-1.5 [&_td]:align-top">
                            <tr class="border-b border-line/60"><td class="pr-3 font-mono">{{ __('customer_name') }}</td><td>{{ __('Required') }}</td></tr>
                            <tr class="border-b border-line/60"><td class="pr-3 font-mono">{{ __('contact_number') }}</td><td>{{ __('Required; Philippine mobile number (0917 123 4567)') }}</td></tr>
                            <tr class="border-b border-line/60"><td class="pr-3 font-mono">{{ __('address') }}</td><td>{{ __('Optional') }}</td></tr>
                            <tr class="border-b border-line/60"><td class="pr-3 font-mono">{{ __('area') }}</td><td>{{ __('Required; one of the towns in Settings (Tagum, Panabo…)') }}</td></tr>
                            <tr class="border-b border-line/60"><td class="pr-3 font-mono">{{ __('brand, model') }}</td><td>{{ __('Required') }}</td></tr>
                            <tr class="border-b border-line/60"><td class="pr-3 font-mono">{{ __('bought_at_citi, installed_by_shop') }}</td><td>{{ __('yes or no') }}</td></tr>
                            <tr class="border-b border-line/60"><td class="pr-3 font-mono">{{ __('citi_receipt_no') }}</td><td>{{ __('Optional; letters, numbers and dashes') }}</td></tr>
                            <tr class="border-b border-line/60"><td class="pr-3 font-mono">{{ __('install_date') }}</td><td>{{ __('Optional; a date like 2024-05-20, not in the future') }}</td></tr>
                            <tr><td class="pr-3 font-mono">{{ __('last_service_type, last_service_date') }}</td><td>{{ __('Optional; a service (Cleaning, Repair, Installation) and its date. Sets the warranty and the yearly cleaning call.') }}</td></tr>
                        </tbody>
                    </table>
                </div>
            </section>
        </div>
    @else
        @php
            $ready = count($preview['ready']);
            $dupes = count($preview['duplicates']);
            $problems = count($preview['problems']);
        @endphp

        <div class="mt-4 grid grid-cols-3 gap-3">
            <div class="card"><p class="text-sm text-slate-600">{{ __('Ready to save') }}</p><p class="mt-1 text-[1.75rem] leading-none font-semibold tabular-nums text-emerald-700">{{ $ready }}</p></div>
            <div class="card"><p class="text-sm text-slate-600">{{ __('Already on record') }}</p><p class="mt-1 text-[1.75rem] leading-none font-semibold tabular-nums">{{ $dupes }}</p></div>
            <div class="card"><p class="text-sm text-slate-600">{{ __('With problems') }}</p><p @class(['mt-1 text-[1.75rem] leading-none font-semibold tabular-nums', 'text-rose-700' => $problems > 0])>{{ $problems }}</p></div>
        </div>
        @if ($preview['cut'])
            <p class="mt-3 rounded-xl bg-amber-50 p-3 text-amber-950 ring-1 ring-amber-200">{{ __('Only the first :rows rows were read. Import the rest in a second file.', ['rows' => $maxRows]) }}</p>
        @endif

        <form method="POST" action="{{ route('admin.import.save') }}" class="mt-4 space-y-4">
            @csrf

            @if ($problems > 0)
                <section class="card" aria-labelledby="problems-heading">
                    <h2 id="problems-heading" class="font-semibold">{{ __('Rows that will be skipped') }}</h2>
                    <ul class="mt-3 divide-y divide-line">
                        @foreach ($preview['problems'] as $problem)
                            <li class="py-2">
                                <p class="font-medium">{{ __('Row :number', ['number' => $problem['row']]) }} · {{ $problem['name'] }}</p>
                                <ul class="mt-0.5 list-disc pl-5 text-sm text-rose-800">
                                    @foreach ($problem['errors'] as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($dupes > 0)
                <section class="card" aria-labelledby="dupes-heading">
                    <h2 id="dupes-heading" class="font-semibold">{{ __('Same mobile number, brand and model as a unit on record') }}</h2>
                    <p class="text-sm text-slate-600">{{ __('Skipped unless ticked.') }}</p>
                    <ul class="mt-3 space-y-2">
                        @foreach ($preview['duplicates'] as $row)
                            <li class="flex items-start gap-3">
                                <input type="checkbox" id="keep-{{ $row['row'] }}" name="keep[]" value="{{ $row['row'] }}" class="check">
                                <label for="keep-{{ $row['row'] }}">
                                    <span class="font-medium">{{ __('Row :number', ['number' => $row['row']]) }} · {{ $row['name'] }}</span>
                                    <span class="block text-sm text-slate-600">{{ $row['brand'] }} {{ $row['model'] }} · {{ $row['why'] }}. {{ __('Keep as a separate unit.') }}</span>
                                </label>
                            </li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if ($ready > 0)
                <section class="card" aria-labelledby="ready-heading">
                    <h2 id="ready-heading" class="font-semibold">{{ __('Ready to save') }}</h2>
                    <div class="mt-2 overflow-x-auto">
                        <table class="w-full min-w-[40rem] text-left text-sm">
                            <thead><tr class="border-b border-line text-slate-600"><th class="py-1.5 pr-3 font-medium">{{ __('Row') }}</th><th class="py-1.5 pr-3 font-medium">{{ __('Customer') }}</th><th class="py-1.5 pr-3 font-medium">{{ __('Mobile') }}</th><th class="py-1.5 pr-3 font-medium">{{ __('Town') }}</th><th class="py-1.5 pr-3 font-medium">{{ __('Aircon') }}</th><th class="py-1.5 font-medium">{{ __('Last service') }}</th></tr></thead>
                            <tbody>
                                @foreach ($preview['ready'] as $row)
                                    <tr class="border-b border-line/60">
                                        <td class="py-1.5 pr-3 tabular-nums">{{ $row['row'] }}</td>
                                        <td class="py-1.5 pr-3">{{ $row['name'] }}</td>
                                        <td class="py-1.5 pr-3 tabular-nums">{{ PhoneNumber::format($row['phone']) }}</td>
                                        <td class="py-1.5 pr-3">{{ $row['area'] }}</td>
                                        <td class="py-1.5 pr-3">{{ $row['brand'] }} {{ $row['model'] }}</td>
                                        <td class="py-1.5">{{ $row['last_service'] ? $row['last_service'].' · '.$row['last_service_date'] : '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </section>
            @endif

            <div class="grid gap-2 sm:grid-cols-2">
                <button type="submit" class="btn btn-success btn-lg" @disabled($ready + $dupes === 0)><x-icon name="check" /> {{ trans_choice('Save :count row|Save :count rows', $ready, ['count' => $ready]) }}@if ($dupes) {{ __('(plus any ticked)') }}@endif</button>
                <button type="submit" form="cancel-import" class="btn btn-secondary btn-lg">{{ __('Start over') }}</button>
            </div>
        </form>
        <form method="POST" action="{{ route('admin.import.cancel') }}" id="cancel-import">@csrf</form>
    @endif
@endsection
