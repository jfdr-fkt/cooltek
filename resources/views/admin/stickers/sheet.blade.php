@extends('layouts.staff')

@section('title', __('Sticker sheet :number', ['number' => $sheet]))

@section('content')
    @php($phone = config('cooltek.business.phone'))

    <x-back :href="route('admin.stickers.index')" :label="__('QR stickers')" />
    <h1 class="text-2xl font-semibold">{{ __('Sticker sheet :number', ['number' => $sheet]) }}</h1>

    @if ($stickers->isEmpty())
        <p class="card mt-4 text-slate-600">{{ __('Every sticker of this sheet is on an aircon or turned off.') }}</p>
    @else
        <p class="mt-1 text-slate-600">
            {{ trans_choice(':count sticker to print.|:count stickers to print.', $stickers->count(), ['count' => $stickers->count()]) }}
            @if ($leftOut > 0)
                {{ trans_choice(':count already on aircons or turned off is left out.|:count already on aircons or turned off are left out.', $leftOut, ['count' => $leftOut]) }}
            @endif
        </p>
        <button type="button" class="btn btn-primary btn-lg js-only mt-4 w-full" data-print><x-icon name="printer" /> {{ __('Print stickers') }}</button>

        {{-- On screen a preview; on paper 3 x 8 stickers of 63 x 32 mm with dashed cut lines (app.css). --}}
        <div class="sticker-sheet mt-4" data-print-area>
            @foreach ($stickers as $sticker)
                <div class="sticker">
                    <div class="sticker-qr">{!! $sticker['qr'] !!}</div>
                    <div class="min-w-0">
                        <p class="sticker-title">{{ __('Scan to book your next cleaning') }}</p>
                        <p class="sticker-line">{{ __('Cooltek aircon services') }}</p>
                        @if ($phone)
                            <p class="sticker-line">{{ $phone }}</p>
                        @endif
                        <p class="sticker-code">{{ $sticker['short_code'] }}</p>
                    </div>
                </div>
            @endforeach
        </div>

        <form method="POST" action="{{ route('admin.stickers.sheet.retire', $sheet) }}" class="mt-6"
              data-hold="{{ __('Turn off the :count unused stickers of sheet :sheet? Scanning them will show "not found".', ['count' => $stickers->count(), 'sheet' => $sheet]) }}">
            @csrf
            <button type="submit" class="btn btn-secondary w-full text-rose-800"><x-icon name="ban" /> {{ __('Sheet lost? Turn off its unused stickers') }}</button>
        </form>
    @endif
@endsection
