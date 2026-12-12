<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DataRequestStatus;
use App\Enums\DataRequestType;
use App\Http\Controllers\Controller;
use App\Models\DataRequest;
use App\Services\ActivityLogger;
use App\Services\PrivacyService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Privacy requests from customers (access, correction, deletion). */
class DataRequestController extends Controller
{
    public function index(Request $request): View
    {
        $status = $request->query('status', 'pending');
        $status = in_array($status, ['pending', 'completed', 'rejected'], true) ? $status : 'pending';

        return view('admin.data-requests.index', [
            'status' => $status,
            'requests' => DataRequest::query()
                ->where('status', $status)
                ->orderBy($status === 'pending' ? 'created_at' : 'handled_at', $status === 'pending' ? 'asc' : 'desc')
                ->paginate(20)
                ->withQueryString(),
        ]);
    }

    public function show(DataRequest $dataRequest): View
    {
        $dataRequest->load(['customer.area', 'customer.units.warranties', 'handledBy:user_id,full_name']);

        $bookings = $dataRequest->customer
            ? $dataRequest->customer->bookings()->with(['services', 'report'])->latest('created_at')->get()
            : collect();

        ActivityLogger::log('privacy.request_viewed', 'privacy', $dataRequest->request_id);

        return view('admin.data-requests.show', ['dataRequest' => $dataRequest, 'bookings' => $bookings]);
    }

    public function resolve(Request $request, DataRequest $dataRequest, PrivacyService $privacy): RedirectResponse
    {
        abort_unless($dataRequest->status === DataRequestStatus::Pending, 409, 'This request was already handled.');

        $data = $request->validate([
            'decision' => ['required', Rule::in(['complete', 'reject'])],
            'resolution_note' => ['required', 'string', 'max:255'],
            'confirm_identity' => ['accepted'],
            'confirm_delete' => [Rule::requiredIf(
                $request->input('decision') === 'complete' && $dataRequest->request_type === DataRequestType::Deletion
            ), 'nullable', 'accepted'],
        ], [
            'confirm_identity.accepted' => __('Confirm that you verified the person by calling the number on record.'),
            'confirm_delete.required' => __('Tick the box to confirm that the customer\'s personal data will be removed.'),
        ]);

        if ($data['decision'] === 'complete' && $dataRequest->request_type === DataRequestType::Deletion && $dataRequest->customer) {
            $privacy->anonymizeCustomer($dataRequest->customer, $request->user());
        }

        $dataRequest->status = $data['decision'] === 'complete' ? DataRequestStatus::Completed : DataRequestStatus::Rejected;
        $dataRequest->resolution_note = $data['resolution_note'];
        $dataRequest->handled_by = $request->user()->user_id;
        $dataRequest->handled_at = now();
        $dataRequest->save();

        ActivityLogger::log('privacy.request_'.$dataRequest->status->value, 'privacy', $dataRequest->request_id, null, [
            'request_type' => $dataRequest->request_type,
        ]);

        return redirect()->route('admin.data-requests.index')->with('status', __('Request :code marked :status.', ['code' => $dataRequest->reference_code, 'status' => $dataRequest->status->label()]));
    }
}
