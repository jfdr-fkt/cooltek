<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\SaveUnitRequest;
use App\Models\AcUnit;
use App\Models\Customer;
use App\Services\ActivityLogger;
use App\Services\WarrantyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * A customer's aircons (Table 8.7). Changing where or when a unit was bought or installed recalculates
 * its Citi Hardware warranty. A unit that a job or a QR sticker points to cannot be deleted: its
 * history would be lost.
 */
class UnitController extends Controller
{
    /** The fields that decide the Citi Hardware warranty. */
    private const CITI_FIELDS = ['bought_at_citi', 'installed_by_shop', 'install_date', 'purchase_date'];

    public function create(Customer $customer): View
    {
        abort_if($customer->isRemoved(), 409, __('This customer\'s personal data was removed, so the record cannot be edited.'));

        return view('admin.customers.unit', ['customer' => $customer, 'unit' => new AcUnit, 'canDelete' => false]);
    }

    public function store(SaveUnitRequest $request, Customer $customer, WarrantyService $warranties): RedirectResponse
    {
        abort_if($customer->isRemoved(), 409, __('This customer\'s personal data was removed, so the record cannot be edited.'));

        $unit = DB::transaction(function () use ($request, $customer, $warranties): AcUnit {
            $unit = $customer->units()->create($request->validated());
            $warranties->ensureCitiWarranties($unit);

            return $unit;
        });

        ActivityLogger::log('unit.created', 'customers', $unit->unit_id, null, ['customer_id' => $customer->customer_id, 'brand' => $unit->brand, 'model' => $unit->model]);

        return redirect()->route('admin.customers.show', $customer)->with('status', __(':unit added.', ['unit' => $unit->label()]));
    }

    public function edit(AcUnit $unit): View
    {
        return view('admin.customers.unit', ['customer' => $unit->customer, 'unit' => $unit, 'canDelete' => ! $unit->hasHistory()]);
    }

    public function update(SaveUnitRequest $request, AcUnit $unit, WarrantyService $warranties): RedirectResponse
    {
        $unit->fill($request->validated());

        if (! $unit->isDirty()) {
            return redirect()->route('admin.customers.show', $unit->customer_id)->with('status', __('Nothing was changed.'));
        }

        $changed = array_keys($unit->getDirty());
        $old = array_intersect_key($unit->getRawOriginal(), array_flip($changed));

        DB::transaction(function () use ($unit, $warranties): void {
            $recalculate = $unit->isDirty(self::CITI_FIELDS);
            $unit->save();

            if ($recalculate) {
                $warranties->refreshCitiWarranties($unit);
            }
        });

        ActivityLogger::log('unit.updated', 'customers', $unit->unit_id, $old, $unit->only($changed));

        return redirect()->route('admin.customers.show', $unit->customer_id)->with('status', __(':unit saved.', ['unit' => $unit->label()]));
    }

    public function destroy(AcUnit $unit): RedirectResponse
    {
        if ($unit->hasHistory()) {
            return back()->with('error', __('Jobs or a QR sticker point to this aircon, so it stays on record.'));
        }

        // Its warranties and follow-up calls go with it.
        DB::transaction(fn () => $unit->delete());

        ActivityLogger::log('unit.deleted', 'customers', $unit->unit_id, null, ['customer_id' => $unit->customer_id]);

        return redirect()->route('admin.customers.show', $unit->customer_id)->with('status', __(':unit deleted.', ['unit' => $unit->label()]));
    }
}
