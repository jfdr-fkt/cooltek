<?php

namespace App\Services;

use App\Enums\WarrantyStatus;
use App\Enums\WarrantyType;
use App\Models\AcUnit;
use App\Models\Customer;
use App\Models\ServiceArea;
use App\Models\ServiceType;
use App\Models\User;
use App\Models\Warranty;
use App\Support\PhoneNumber;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Import of the shop's existing customers and units from a CSV file (feature F8, Table 8.17).
 * Every row is checked and shown in a preview; problem rows are listed with their row number and
 * skipped; a unit already on record (same mobile number, brand and model) is flagged and only kept
 * if the administrator says so. Nothing is saved until the preview is confirmed.
 */
class CustomerImportService
{
    /** The template's columns, in order. */
    public const COLUMNS = [
        'customer_name', 'contact_number', 'address', 'area', 'brand', 'model',
        'bought_at_citi', 'installed_by_shop', 'citi_receipt_no', 'install_date',
        'last_service_type', 'last_service_date',
    ];

    private const REQUIRED = ['customer_name', 'contact_number', 'area', 'brand', 'model'];

    public const MAX_ROWS = 500;

    /**
     * @return array{ready: list<array<string, mixed>>, duplicates: list<array<string, mixed>>, problems: list<array{row: int, name: string, errors: list<string>}>, total: int, cut: bool}
     */
    public function read(string $path): array
    {
        $handle = fopen($path, 'r');
        $firstLine = (string) fgets($handle);
        rewind($handle);
        // Excel set to a European region saves with semicolons; both work.
        $delimiter = substr_count($firstLine, ';') > substr_count($firstLine, ',') ? ';' : ',';

        $header = fgetcsv($handle, null, $delimiter, '"', '') ?: [];
        $header = array_map(fn ($name) => strtolower(trim(preg_replace('/^\xEF\xBB\xBF/', '', (string) $name))), $header);
        $missing = array_diff(self::REQUIRED, $header);

        if ($missing !== []) {
            fclose($handle);

            throw ValidationException::withMessages([
                'file' => __('The file is missing these columns: :columns. Start from the template.', ['columns' => implode(', ', $missing)]),
            ]);
        }

        $areas = ServiceArea::query()->active()->get()->keyBy(fn (ServiceArea $area): string => mb_strtolower($area->area_name));
        $services = ServiceType::query()->active()->get();
        $result = ['ready' => [], 'duplicates' => [], 'problems' => [], 'total' => 0, 'cut' => false];
        $rows = [];
        $line = 1;

        while (($cells = fgetcsv($handle, null, $delimiter, '"', '')) !== false) {
            $line++;

            if (count(array_filter($cells, fn ($cell) => trim((string) $cell) !== '')) === 0) {
                continue;
            }

            if (count($rows) >= self::MAX_ROWS) {
                $result['cut'] = true;
                break;
            }

            $cells = array_pad(array_slice($cells, 0, count($header)), count($header), '');
            $rows[$line] = array_map(fn ($cell) => trim((string) $cell), array_combine($header, $cells));
        }

        fclose($handle);
        $result['total'] = count($rows);

        $onRecord = $this->unitsOnRecord(collect($rows)->pluck('contact_number'));
        $seen = [];

        foreach ($rows as $number => $data) {
            $errors = $this->check($data, $areas, $services);

            if ($errors !== []) {
                $result['problems'][] = ['row' => $number, 'name' => $data['customer_name'] ?: __('(no name)'), 'errors' => $errors];

                continue;
            }

            $row = $this->clean($number, $data, $areas, $services);
            $key = $this->unitKey($row['phone'], $row['brand'], $row['model']);

            if (isset($onRecord[$key]) || isset($seen[$key])) {
                $result['duplicates'][] = $row + ['why' => isset($onRecord[$key]) ? __('Already on record') : __('Repeated in this file')];
            } else {
                $result['ready'][] = $row;
            }

            $seen[$key] = true;
        }

        return $result;
    }

    /**
     * Save the confirmed rows: a customer per mobile number (an existing customer is reused and
     * their details are not overwritten), a unit per row, and its warranties.
     *
     * @param  list<array<string, mixed>>  $rows
     * @return array{customers: int, units: int}
     */
    public function save(array $rows, User $admin): array
    {
        return DB::transaction(function () use ($rows, $admin) {
            $newCustomers = 0;
            $shopMonths = (int) config('cooltek.warranty.shop_months');
            $today = CarbonImmutable::today();

            foreach ($rows as $row) {
                $customer = Customer::findByPhone($row['phone']);

                if ($customer === null) {
                    $customer = Customer::create(['area_id' => $row['area_id'], 'full_name' => $row['name'], 'contact_number' => $row['phone'], 'address' => $row['address']]);
                    $newCustomers++;
                }

                $unit = AcUnit::create([
                    'customer_id' => $customer->customer_id,
                    'brand' => $row['brand'],
                    'model' => $row['model'],
                    'bought_at_citi' => $row['bought_at_citi'],
                    'citi_receipt_no' => $row['citi_receipt_no'],
                    'installed_by_shop' => $row['installed_by_shop'],
                    'install_date' => $row['install_date'],
                    'last_service_type_id' => $row['last_service_type_id'],
                    'last_service_date' => $row['last_service_date'],
                ]);

                // The shop warranty of the last service (3 months from it), shown as active or expired.
                if ($row['last_service_date']) {
                    $start = CarbonImmutable::parse($row['last_service_date']);
                    $end = $start->addMonthsNoOverflow($shopMonths);
                    Warranty::create(['unit_id' => $unit->unit_id, 'warranty_type' => WarrantyType::ShopService, 'start_date' => $start, 'end_date' => $end, 'status' => $end->lt($today) ? WarrantyStatus::Expired : WarrantyStatus::Active]);
                }

                app(WarrantyService::class)->ensureCitiWarranties($unit);
            }

            ActivityLogger::log('import.saved', 'settings', null, null, ['units' => count($rows), 'new_customers' => $newCustomers], $admin);

            return ['customers' => $newCustomers, 'units' => count($rows)];
        });
    }

    /** Problems with one row, in plain words (empty when the row is fine). */
    private function check(array $data, Collection $areas, Collection $services): array
    {
        $validator = Validator::make($data, [
            'customer_name' => ['required', 'string', 'max:100'],
            'contact_number' => ['required', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'area' => ['required', 'string'],
            'brand' => ['required', 'string', 'max:50'],
            'model' => ['required', 'string', 'max:80'],
            'bought_at_citi' => ['nullable', 'in:yes,no,Yes,No,YES,NO'],
            'installed_by_shop' => ['nullable', 'in:yes,no,Yes,No,YES,NO'],
            'citi_receipt_no' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/'],
            'install_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'last_service_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today', 'required_with:last_service_type'],
        ], [
            'required' => __('The :attribute is missing.'),
            'in' => __('The :attribute must be yes or no.'),
            'date_format' => __('The :attribute must be a date like 2025-03-14.'),
            'before_or_equal' => __('The :attribute is in the future.'),
            'required_with' => __('The last service date is missing.'),
            'regex' => __('The :attribute may only have letters, numbers and dashes.'),
            'max' => __('The :attribute is too long.'),
        ], [
            'customer_name' => __('customer name'), 'contact_number' => __('mobile number'), 'bought_at_citi' => __('bought at Citi column'),
            'installed_by_shop' => __('installed by shop column'), 'citi_receipt_no' => __('Citi receipt number'),
            'install_date' => __('install date'), 'last_service_date' => __('last service date'),
        ]);

        $errors = $validator->errors()->all();

        if (filled($data['contact_number'] ?? null) && ! PhoneNumber::isValid(PhoneNumber::normalize($data['contact_number']))) {
            $errors[] = __('The mobile number is not a Philippine mobile number (09XX XXX XXXX).');
        }

        if (filled($data['area'] ?? null) && ! $areas->has(mb_strtolower($data['area']))) {
            $errors[] = __('The area ":area" is not one of the towns in Settings.', ['area' => $data['area']]);
        }

        if (filled($data['last_service_type'] ?? null) && $this->service($data['last_service_type'], $services) === null) {
            $errors[] = __('The last service type ":service" is not one of the services.', ['service' => $data['last_service_type']]);
        }

        return $errors;
    }

    /** @return array<string, mixed> */
    private function clean(int $number, array $data, Collection $areas, Collection $services): array
    {
        $area = $areas[mb_strtolower($data['area'])];
        $service = filled($data['last_service_type'] ?? null) ? $this->service($data['last_service_type'], $services) : null;

        return [
            'row' => $number,
            'name' => $data['customer_name'],
            'phone' => PhoneNumber::normalize($data['contact_number']),
            'address' => ($data['address'] ?? '') ?: null,
            'area_id' => $area->area_id,
            'area' => $area->area_name,
            'brand' => $data['brand'],
            'model' => $data['model'],
            'bought_at_citi' => strtolower($data['bought_at_citi'] ?? '') === 'yes',
            'installed_by_shop' => strtolower($data['installed_by_shop'] ?? '') === 'yes',
            'citi_receipt_no' => ($data['citi_receipt_no'] ?? '') ?: null,
            'install_date' => ($data['install_date'] ?? '') ?: null,
            'last_service_type_id' => $service?->service_type_id,
            'last_service' => $service?->type_name,
            'last_service_date' => ($data['last_service_date'] ?? '') ?: null,
        ];
    }

    /** "Cleaning", "cleaning" or just "repair" for "Repair / Troubleshooting". */
    private function service(string $name, Collection $services): ?ServiceType
    {
        $name = mb_strtolower(trim($name));

        return $services->first(fn (ServiceType $service): bool => mb_strtolower($service->type_name) === $name)
            ?? $services->first(fn (ServiceType $service): bool => str_contains(mb_strtolower($service->type_name), $name));
    }

    /**
     * Units already on record for the file's mobile numbers, keyed like unitKey().
     *
     * @return array<string, true>
     */
    private function unitsOnRecord(Collection $phones): array
    {
        $hashes = $phones->map(fn ($phone) => PhoneNumber::normalize((string) $phone))
            ->filter(fn ($phone) => PhoneNumber::isValid($phone))
            ->map(fn ($phone) => PhoneNumber::hash($phone))->unique()->values();

        return Customer::query()->whereIn('contact_hash', $hashes)->with('units')->get()
            ->flatMap(fn (Customer $customer) => $customer->units->map(fn (AcUnit $unit) => $this->unitKey($customer->contact_number, $unit->brand, $unit->model)))
            ->mapWithKeys(fn (string $key) => [$key => true])
            ->all();
    }

    private function unitKey(string $phone, string $brand, string $model): string
    {
        return PhoneNumber::normalize($phone).'|'.mb_strtolower(trim($brand)).'|'.mb_strtolower(trim($model));
    }
}
