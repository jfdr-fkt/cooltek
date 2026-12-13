<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;

/** Add or correct a customer's aircon (unit). */
class SaveUnitRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->isAdmin();
    }

    protected function prepareForValidation(): void
    {
        $boughtAtCiti = $this->boolean('bought_at_citi');
        $receipt = trim((string) $this->input('citi_receipt_no'));

        $this->merge([
            'brand' => trim((string) $this->input('brand')),
            'model' => trim((string) $this->input('model')),
            'bought_at_citi' => $boughtAtCiti,
            'citi_receipt_no' => $boughtAtCiti && $receipt !== '' ? $receipt : null,
            'installed_by_shop' => $this->boolean('installed_by_shop'),
        ]);
    }

    /** @return array<string, list<mixed>> */
    public function rules(): array
    {
        return [
            'brand' => ['required', 'string', 'max:50'],
            'model' => ['required', 'string', 'max:80'],
            'bought_at_citi' => ['required', 'boolean'],
            'citi_receipt_no' => ['nullable', 'string', 'max:30'],
            'purchase_date' => ['nullable', 'date_format:Y-m-d', 'after:1999-12-31', 'before_or_equal:today'],
            'installed_by_shop' => ['required', 'boolean'],
            'install_date' => array_values(array_filter([
                'nullable', 'date_format:Y-m-d', 'after:1999-12-31', 'before_or_equal:today',
                $this->filled('purchase_date') ? 'after_or_equal:purchase_date' : null,
            ])),
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'purchase_date.before_or_equal' => __('The purchase date cannot be in the future.'),
            'install_date.before_or_equal' => __('The installation date cannot be in the future.'),
            'install_date.after_or_equal' => __('The installation date cannot be before the purchase date.'),
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'brand' => __('brand'),
            'model' => __('model'),
            'citi_receipt_no' => __('receipt number'),
            'purchase_date' => __('purchase date'),
            'install_date' => __('installation date'),
        ];
    }
}
