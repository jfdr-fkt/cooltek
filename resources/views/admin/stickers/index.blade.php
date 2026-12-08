@extends('layouts.staff')

@section('title', 'QR stickers for aircons')

@use('Carbon\CarbonImmutable')

@section('content')
    <x-back :href="route('menu')" label="More" />
    <h1 class="text-2xl font-semibold">QR stickers for aircons</h1>
    <p class="mt-1 text-slate-600">
        After a job, the technician sticks one on the aircon and types its code in the job report.
        Scanning it shows the customer that aircon's services and warranty, and books it again in two taps.
    </p>

    <x-error-summary class="mt-4" />

    <form method="POST" action="{{ route('admin.stickers.store') }}" class="mt-4">
        @csrf
        <button type="submit" class="btn btn-primary btn-lg w-full"><x-icon name="plus" /> Make a sheet of {{ $perSheet }} stickers</button>
    </form>

    <h2 class="section-title mt-6">Sheets</h2>
    @if ($sheets->isEmpty())
        <p class="card text-slate-600">No sheets yet.</p>
    @else
        <ul class="list">
            @foreach ($sheets as $sheet)
                <li>
                    <a href="{{ route('admin.stickers.sheet', $sheet->batch_no) }}" class="list-row">
                        <span class="list-icon"><x-icon name="qr" /></span>
                        <span class="min-w-0 flex-1">
                            <span class="block font-medium">Sheet {{ $sheet->batch_no }}</span>
                            <span class="block text-sm text-slate-600">
                                {{ CarbonImmutable::parse($sheet->made_at)->format('M j, Y') }} · {{ $sheet->used }} on aircons · {{ $sheet->free }} left
                            </span>
                        </span>
                        <x-icon name="chevron-right" class="text-slate-400" />
                    </a>
                </li>
            @endforeach
        </ul>
    @endif

    <ul class="mt-4 list-disc space-y-1 pl-5 text-sm text-slate-600">
        <li>Print on A4 or letter sticker paper at actual size (100%), then cut along the dashed lines.</li>
        <li>Stick it on the side of the indoor unit, where a phone can reach it and the air does not blow on it.</li>
        <li>Sticker lost, or on the wrong aircon? Open that customer's booking and turn its code off.</li>
    </ul>
@endsection
