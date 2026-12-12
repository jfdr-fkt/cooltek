<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogger;
use App\Services\ReportService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** S12 Dashboard and Reports: a date range, the numbers, charts, CSV export and a printable page. */
class ReportController extends Controller
{
    public function __construct(private readonly ReportService $reports) {}

    public function index(Request $request): View
    {
        [$from, $to] = $this->range($request);
        $today = CarbonImmutable::today();

        return view('admin.reports.index', [
            'report' => $this->reports->build($from, $to),
            'presets' => [
                __('This month') => [$today->startOfMonth(), $today],
                __('Last month') => [$today->subMonthNoOverflow()->startOfMonth(), $today->subMonthNoOverflow()->endOfMonth()],
                __('Last 90 days') => [$today->subDays(89), $today],
                __('This year') => [$today->startOfYear(), $today],
            ],
        ]);
    }

    /** The completed jobs of the range as a CSV file (opens in Excel or Google Sheets). */
    public function export(Request $request): StreamedResponse
    {
        [$from, $to] = $this->range($request);
        $rows = $this->reports->rows($from, $to);

        ActivityLogger::log('reports.exported', 'bookings', null, null, ['from' => $from, 'to' => $to, 'rows' => count($rows)], $request->user());

        $name = 'cooltek-jobs-'.$from->format('Y-m-d').'-to-'.$to->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // so Excel reads ₱ and ñ correctly
            fputcsv($out, [__('Date'), __('Booking code'), __('Customer'), __('Town'), __('Services'), __('Technicians'), __('Price'), __('Paid'), __('Paid by')], escape: '');

            foreach ($rows as $row) {
                fputcsv($out, array_map($this->safeCell(...), $row), escape: '');
            }

            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=utf-8', 'Cache-Control' => 'no-store']);
    }

    /**
     * A spreadsheet runs a cell that starts with = + - @ (or a tab or return) as a formula, so text
     * typed by customers (a name like "=HYPERLINK(...)") is made plain with a leading apostrophe.
     */
    private function safeCell(mixed $value): string
    {
        $text = (string) $value;

        return $text !== '' && ! is_numeric($text) && str_contains("=+-@\t\r", $text[0]) ? "'".$text : $text;
    }

    /** @return array{CarbonImmutable, CarbonImmutable} this month by default; at most one year */
    private function range(Request $request): array
    {
        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $to = isset($data['to']) ? CarbonImmutable::parse($data['to']) : CarbonImmutable::today();
        $from = isset($data['from']) ? CarbonImmutable::parse($data['from']) : $to->startOfMonth();

        if ($from->diffInDays($to) > 366) {
            $from = $to->subYear()->addDay();
        }

        return [$from->startOfDay(), $to->startOfDay()];
    }
}
