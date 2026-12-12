<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\CustomerImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;

/**
 * S14 import of existing customer and unit records: upload a CSV, check the preview, save.
 * Between upload and save the checked rows wait in the session, encrypted (they hold names and
 * numbers), and are dropped once saved or cancelled. The uploaded file itself is never kept.
 */
class ImportController extends Controller
{
    private const SESSION_KEY = 'import_preview';

    public function __construct(private readonly CustomerImportService $imports) {}

    public function index(Request $request): View
    {
        return view('admin.import.index', [
            'preview' => $this->preview($request),
            'columns' => CustomerImportService::COLUMNS,
            'maxRows' => CustomerImportService::MAX_ROWS,
        ]);
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:1024'],
        ], ['file.mimes' => __('Upload a CSV file. In Excel: File, Save As, "CSV UTF-8".')]);

        $preview = $this->imports->read($request->file('file')->getRealPath());
        $request->session()->put(self::SESSION_KEY, Crypt::encryptString(json_encode($preview)));

        return redirect()->route('admin.import');
    }

    public function save(Request $request): RedirectResponse
    {
        $preview = $this->preview($request) ?? abort(404);
        $keep = array_map('intval', (array) $request->input('keep', []));

        $rows = [
            ...$preview['ready'],
            ...array_values(array_filter($preview['duplicates'], fn (array $row): bool => in_array($row['row'], $keep, true))),
        ];

        if ($rows === []) {
            return redirect()->route('admin.import')->with('error', __('There are no rows to save.'));
        }

        $saved = $this->imports->save($rows, $request->user());
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('admin.import')->with('status', __('Saved :units units for :customers new customers (existing customers were matched by mobile number).', ['units' => $saved['units'], 'customers' => $saved['customers']]));
    }

    public function cancel(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('admin.import');
    }

    /** The template: the columns, and one made-up example row to copy. */
    public function template(): Response
    {
        $example = ['Juan Dela Cruz', '0917 123 4567', 'Purok 3, Visayan Village', 'Tagum', 'Carrier', '1.0 HP Inverter', 'yes', 'yes', 'CH-102938', '2024-05-20', 'Cleaning', '2025-11-03'];
        $csv = "\xEF\xBB\xBF".implode(',', CustomerImportService::COLUMNS)."\n".implode(',', array_map(fn ($cell) => str_contains($cell, ',') ? '"'.$cell.'"' : $cell, $example))."\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=utf-8',
            'Content-Disposition' => 'attachment; filename="customer_unit_import_template.csv"',
        ]);
    }

    /** @return array<string, mixed>|null */
    private function preview(Request $request): ?array
    {
        $stored = $request->session()->get(self::SESSION_KEY);

        return is_string($stored) ? json_decode(Crypt::decryptString($stored), true) : null;
    }
}
