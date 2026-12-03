<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreSaleReturnRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'sale_id' => ['nullable', 'integer', 'exists:sales,id'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'refund_method' => ['required', 'string', 'in:cash,card,bank_transfer,credit_adjustment'],
            'reason' => ['required', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->input('refund_method') === 'credit_adjustment') {
                if (empty($this->input('customer_id')) && empty($this->input('sale_id'))) {
                    $validator->errors()->add(
                        'customer_id',
                        'Please select the customer account for a credit adjustment return.'
                    );
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Please add at least one product to return.',
            'items.min' => 'Please add at least one product to return.',
            'items.*.quantity.min' => 'Return quantity must be at least 0.01.',
            'reason.required' => 'Please provide a return reason.',
        ];
    }
}
