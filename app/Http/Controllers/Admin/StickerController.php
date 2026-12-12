<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Models\UnitSticker;
use App\Services\StickerService;
use App\Support\QrCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * QR stickers for aircons: print sheets, put a sticker on a unit from its booking, turn codes off.
 * Technicians link stickers in the job report (JobReportService).
 */
class StickerController extends Controller
{
    public function __construct(private readonly StickerService $stickers) {}

    public function index(): View
    {
        // One grouped query: per sheet, how many are on units and how many are still free.
        $sheets = DB::table('unit_stickers')
            ->whereNotNull('batch_no')
            ->selectRaw('batch_no, min(created_at) as made_at, count(unit_id) as used')
            ->selectRaw('sum(case when unit_id is null and retired_at is null then 1 else 0 end) as free')
            ->groupBy('batch_no')
            ->orderByDesc('batch_no')
            ->limit(30)
            ->get();

        return view('admin.stickers.index', [
            'sheets' => $sheets,
            'perSheet' => (int) config('cooltek.stickers.per_sheet'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $sheet = $this->stickers->makeSheet($request->user());

        return redirect()->route('admin.stickers.sheet', $sheet)
            ->with('status', __('Sheet :sheet is ready. Print it on sticker paper.', ['sheet' => $sheet]));
    }

    /** The printable sheet: only stickers still free, so a reprint never repeats one already on a unit. */
    public function sheet(int $sheet): View
    {
        $total = UnitSticker::query()->where('batch_no', $sheet)->count();
        abort_if($total === 0, 404);

        $free = UnitSticker::query()->active()->where('batch_no', $sheet)->whereNull('unit_id')->orderBy('sticker_id')->get();

        return view('admin.stickers.sheet', [
            'sheet' => $sheet,
            'stickers' => $free->map(fn (UnitSticker $sticker): array => [
                'short_code' => $sticker->short_code,
                // A small white border is enough: the sticker around the code is white too.
                'qr' => QrCode::inlineSvg($sticker->url(), __('QR code :code', ['code' => $sticker->short_code]), margin: 1),
            ]),
            'leftOut' => $total - $free->count(),
        ]);
    }

    public function retireSheet(Request $request, int $sheet): RedirectResponse
    {
        $count = $this->stickers->retireUnused($sheet, $request->user());

        return redirect()->route('admin.stickers.index')
            ->with('status', $count > 0
                ? __('Turned off :count unused stickers of sheet :sheet.', ['count' => $count, 'sheet' => $sheet])
                : __('Sheet :sheet has no unused stickers.', ['sheet' => $sheet]));
    }

    public function retire(Request $request, UnitSticker $sticker): RedirectResponse
    {
        $this->stickers->retire($sticker, $request->user());

        return back()->with('status', __(':code is turned off. Scanning it now shows "not found".', ['code' => $sticker->short_code]));
    }

    /** Put a sticker on the unit of a completed job (when the technician did not type its code). */
    public function link(Request $request, Booking $booking): RedirectResponse
    {
        abort_if($booking->unit_id === null, 404);

        $data = $request->validate([
            'sticker_code' => ['required', 'string', 'max:12', 'regex:/^[A-Za-z0-9 \-]+$/'],
        ], [], ['sticker_code' => __('sticker code')]);

        $sticker = $this->stickers->link($data['sticker_code'], $booking->unit, $request->user());

        return redirect()->route('admin.bookings.show', $booking)->with('status', __('Sticker :code is on this aircon now.', ['code' => $sticker->short_code]));
    }
}
