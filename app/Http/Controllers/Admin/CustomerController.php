<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\UpdateCustomerRequest;
use App\Models\Customer;
use App\Models\ServiceArea;
use App\Services\ActivityLogger;
use App\Services\PrivacyService;
use App\Support\PhoneNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Customer and unit records (proposal feature 6). Bookings and the import create customers; here
 * staff find one, correct their details and aircons, and remove a record.
 *
 * The mobile number and address are encrypted, so the search matches part of a name or a whole
 * mobile number (through its keyed hash), never part of a number or an address.
 *
 * A customer with no jobs can be deleted (a duplicate or a mistake). A customer with jobs keeps the
 * record so the reports stay right; only their personal data can be removed (RA 10173).
 */
class CustomerController extends Controller
{
    /** Jobs listed on a customer's page, newest first. */
    private const BOOKINGS_SHOWN = 20;

    public function index(Request $request): View
    {
        $search = mb_substr(trim((string) $request->query('q')), 0, 100);
        $phone = PhoneNumber::normalize($search);

        $customers = Customer::query()
            ->with('area:area_id,area_name')
            ->withCount(['units', 'bookings'])
            ->when($search !== '', function (Builder $query) use ($search, $phone): void {
                if (PhoneNumber::isValid($phone)) {
                    $query->wherePhone($phone);
                } else {
                    $query->where('full_name', 'like', '%'.str_replace(['\\', '%', '_'], '', $search).'%');
                }
            })
            ->orderBy('full_name')
            ->orderBy('customer_id')
            ->paginate(20)
            ->withQueryString();

        return view('admin.customers.index', ['customers' => $customers, 'search' => $search]);
    }

    public function show(Customer $customer): View
    {
        $customer->load([
            'area',
            'units' => fn ($query) => $query->withCount('bookings')->orderBy('unit_id'),
            'units.warranties' => fn ($query) => $query->orderBy('end_date'),
            'units.activeStickers',
        ])->loadCount('bookings');

        return view('admin.customers.show', [
            'customer' => $customer,
            'bookings' => $customer->bookings()
                ->with(['services', 'report:report_id,booking_id,amount_paid'])
                ->orderByDesc('created_at')
                ->orderByDesc('booking_id')
                ->limit(self::BOOKINGS_SHOWN)
                ->get(),
        ]);
    }

    public function edit(Customer $customer): View|RedirectResponse
    {
        if ($customer->isRemoved()) {
            return redirect()->route('admin.customers.show', $customer)->with('error', __('This customer\'s personal data was removed, so the record cannot be edited.'));
        }

        return view('admin.customers.edit', ['customer' => $customer, 'areas' => $this->areasFor($customer)]);
    }

    public function update(UpdateCustomerRequest $request, Customer $customer): RedirectResponse
    {
        abort_if($customer->isRemoved(), 409, __('This customer\'s personal data was removed, so the record cannot be edited.'));

        $customer->fill($request->validated());

        if (! $customer->isDirty()) {
            return redirect()->route('admin.customers.show', $customer)->with('status', __('Nothing was changed.'));
        }

        $changed = array_keys($customer->getDirty());
        $old = array_intersect_key($customer->getOriginal(), array_flip($changed));
        $customer->save();

        ActivityLogger::log('customer.updated', 'customers', $customer->customer_id, $old, $customer->only($changed));

        return redirect()->route('admin.customers.show', $customer)->with('status', __('Customer details saved.'));
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        if ($customer->bookings()->exists()) {
            return back()->with('error', __('This customer has jobs on record, so the record stays for the reports. Remove their personal data instead.'));
        }

        $units = $customer->units()->count();

        // The customer's aircons, their warranties and follow-up calls go with the record.
        DB::transaction(fn () => $customer->delete());

        ActivityLogger::log('customer.deleted', 'customers', $customer->customer_id, null, ['units' => $units]);

        return redirect()->route('admin.customers.index')->with('status', __('Customer record deleted.'));
    }

    public function removePersonalData(Request $request, Customer $customer, PrivacyService $privacy): RedirectResponse
    {
        abort_if($customer->isRemoved(), 409, __('This customer\'s personal data was already removed.'));

        $privacy->anonymizeCustomer($customer, $request->user());

        return redirect()->route('admin.customers.show', $customer)
            ->with('status', __('Personal data removed. The job records stay, without the name, number or address.'));
    }

    /**
     * The towns to choose from: the active ones, and the customer's own even if it was turned off.
     *
     * @return Collection<int, ServiceArea>
     */
    private function areasFor(Customer $customer): Collection
    {
        return ServiceArea::query()
            ->where(fn (Builder $query) => $query->active()->orWhere('area_id', $customer->area_id))
            ->orderBy('area_name')
            ->get();
    }
}
