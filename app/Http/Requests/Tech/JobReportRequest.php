<?php

namespace App\Http\Requests\Tech;

use App\Models\Booking;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Job report and payment (S10). "Save draft" accepts partial data; "Mark completed"
 * requires the unit, the work done, the assessed price and the payment.
 */
class JobReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Booking $booking */
        $booking = $this->route('booking');

        return $this->user()?->can('work', $booking) ?? false;
    }

    public function completing(): bool
    {
        return $this->input('action') === 'complete';
    }

    public function rules(): array
    {
        /** @var Booking $booking */
        $booking = $this->route('booking');
        $complete = $this->completing();
        $newUnit = $complete && ! $this->filled('unit_id');

        return [
            'action' => ['required', Rule::in(['draft', 'complete'])],

            // The unit must belong to THIS booking's customer (blocks tampering with unit_id).
            'unit_id' => ['nullable', 'integer', Rule::exists('ac_units', 'unit_id')->where('customer_id', $booking->customer_id)],
            'brand' => [$newUnit ? 'required' : 'nullable', 'string', 'max:50'],
            'model' => [$newUnit ? 'required' : 'nullable', 'string', 'max:80'],
            'bought_at_citi' => ['sometimes', 'boolean'],
            'citi_receipt_no' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9\-]+$/'],
            'purchase_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'installed_by_shop' => ['sometimes', 'boolean'],
            'install_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            // Printed under the QR, e.g. AC-4F9K2Q. Whether it is free is checked when it is linked.
            'sticker_code' => ['nullable', 'string', 'max:12', 'regex:/^[A-Za-z0-9 \-]+$/'],

            'findings' => ['nullable', 'string', 'max:2000'],
            'work_done' => [$complete ? 'required' : 'nullable', 'string', 'max:2000'],
            'assessed_price' => [$complete ? 'required' : 'nullable', 'numeric', 'min:0', 'max:500000', 'decimal:0,2'],
            'payment_method' => [$complete ? 'required' : 'nullable', Rule::in(['cash', 'gcash'])],
            'amount_paid' => [$complete ? 'required' : 'nullable', 'numeric', 'min:0', 'max:500000', 'decimal:0,2'],
            'payment_reference' => [
                $complete && $this->input('payment_method') === 'gcash' ? 'required' : 'nullable',
                'string', 'max:40', 'regex:/^[A-Za-z0-9 \-]+$/',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'brand.required' => __('Choose the customer\'s unit or enter the brand of a new unit.'),
            'model.required' => __('Enter the model or capacity of the new unit.'),
            'payment_reference.required' => __('Enter the GCash reference number.'),
        ];
    }

    public function attributes(): array
    {
        return [
            'unit_id' => __('unit'),
            'sticker_code' => __('sticker code'),
            'assessed_price' => __('assessed price'),
            'amount_paid' => __('amount paid'),
            'payment_reference' => __('GCash reference'),
        ];
    }
}
