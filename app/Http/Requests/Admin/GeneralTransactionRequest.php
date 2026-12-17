<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

class GeneralTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check();
    }

    protected function prepareForValidation(): void
    {
        $items = $this->input('items');
        if (!is_array($items)) {
            return;
        }

        foreach ($items as $index => $item) {
            $amount = is_array($item) ? ($item['amount'] ?? null) : null;
            if (is_array($item) && (!array_key_exists('amount', $item) || $amount === null || (is_scalar($amount) && trim((string) $amount) === ''))) {
                $items[$index]['amount'] = '0';
            }
        }

        $this->merge(['items' => $items]);
    }

    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:255'],
            'status' => ['required', 'integer', 'in:1,2'],
            'items' => ['required', 'array', 'min:1', 'max:1000'],
            'items.*' => ['required', 'array'],
            'items.*.remark' => ['nullable', 'string', 'max:1000'],
            'items.*.amount' => ['required', 'numeric', 'regex:/^-?\d{1,13}(?:\.\d{1,2})?$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.required' => __('general_transaction.validation.title_required'),
            'title.max' => __('general_transaction.validation.title_max'),
            'status.required' => __('general_transaction.validation.status_required'),
            'status.integer' => __('general_transaction.validation.status_required'),
            'status.in' => __('general_transaction.validation.status_required'),
            'items.required' => __('general_transaction.validation.items_required'),
            'items.array' => __('general_transaction.validation.items_required'),
            'items.min' => __('general_transaction.validation.items_required'),
            'items.*.remark.max' => __('general_transaction.validation.remark_max'),
            'items.*.amount.required' => __('general_transaction.validation.amount_numeric'),
            'items.*.amount.numeric' => __('general_transaction.validation.amount_numeric'),
            'items.*.amount.regex' => __('general_transaction.validation.amount_precision'),
        ];
    }
}
