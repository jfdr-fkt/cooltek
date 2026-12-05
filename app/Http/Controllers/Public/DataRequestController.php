<?php

namespace App\Http\Controllers\Public;

use App\Enums\DataRequestStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDataRequestRequest;
use App\Models\Customer;
use App\Models\DataRequest;
use App\Services\ActivityLogger;
use App\Support\ReferenceCode;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Data subject requests (RA 10173): a customer asks for a copy, a correction or
 * deletion of their data. The shop verifies the person by calling the number on
 * record before acting, so the form itself never shows or changes any data.
 */
class DataRequestController extends Controller
{
    public function create(): View
    {
        return view('public.data-requests.create');
    }

    public function store(StoreDataRequestRequest $request): RedirectResponse
    {
        $data = $request->validated();

        $dataRequest = new DataRequest([
            'full_name' => $data['full_name'],
            'contact_number' => $data['contact_number'],
            'request_type' => $data['request_type'],
            'details' => $data['details'] ?? null,
        ]);
        $dataRequest->customer_id = Customer::findByPhone($data['contact_number'])?->customer_id;
        $dataRequest->status = DataRequestStatus::Pending;
        $dataRequest->reference_code = ReferenceCode::generate(
            'DR',
            fn (string $code) => DataRequest::where('reference_code', $code)->exists(),
        );
        $dataRequest->save();

        ActivityLogger::log('privacy.request_received', 'privacy', $dataRequest->request_id, null, [
            'request_type' => $dataRequest->request_type,
        ]);

        // The page does not say whether the number matched a customer.
        $request->session()->put('data_request_code', $dataRequest->reference_code);

        return redirect()->route('data-requests.received');
    }

    public function received(Request $request): View|RedirectResponse
    {
        $code = $request->session()->get('data_request_code');

        if (! $code) {
            return redirect()->route('data-requests.create');
        }

        return view('public.data-requests.received', ['code' => $code]);
    }
}
