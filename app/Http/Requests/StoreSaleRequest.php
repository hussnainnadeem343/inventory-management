<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    public function rules(): array
    {
        return [
            'items' => ['required', 'array', 'min:1'],
            'items.*.inventory_item_id' => ['required', 'integer', 'exists:inventory_items,id'],
            'items.*.quantity' => ['required', 'numeric', 'min:0.01'],
            'items.*.unit_price' => ['required', 'numeric', 'min:0'],
            'items.*.discount' => ['nullable', 'numeric', 'min:0'],
            'discount' => ['nullable', 'numeric', 'min:0'],
            'tax_percentage' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'tax_amount' => ['nullable', 'numeric', 'min:0'],
            'tax_mode' => ['nullable', 'string', 'in:amount,percent'],
            'payment_method' => ['required', 'string', 'in:cash,card,bank_transfer,credit'],
            'paid_amount' => ['nullable', 'numeric', 'min:0'],
            'customer_id' => ['nullable', 'integer', 'exists:customers,id'],
            'customer_name' => ['nullable', 'string', 'max:255'],
            'customer_phone' => ['nullable', 'string', 'max:50'],
            'notes' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($this->input('payment_method') === 'credit') {
                $customerId = $this->input('customer_id');
                $customerName = trim((string) $this->input('customer_name'));

                if (empty($customerId) && $customerName === '') {
                    $validator->errors()->add(
                        'customer_name',
                        'Please select a registered customer or enter the customer name for credit sales.'
                    );
                }
            }
        });
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Please add at least one product to the sale basket.',
            'items.min' => 'Please add at least one product to the sale basket.',
            'items.*.quantity.min' => 'Product quantity must be at least 0.01.',
            'items.*.unit_price.min' => 'Product price cannot be negative.',
            'tax_percentage.min' => 'Tax percentage cannot be negative.',
            'tax_percentage.max' => 'Tax percentage cannot exceed 100%.',
            'tax_amount.min' => 'Tax amount cannot be negative.',
        ];
    }
}
