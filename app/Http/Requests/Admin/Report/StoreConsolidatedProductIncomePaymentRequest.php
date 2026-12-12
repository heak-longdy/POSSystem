<?php

namespace App\Http\Requests\Admin\Report;

use App\Services\ConsolidatedProductIncomePaymentService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class StoreConsolidatedProductIncomePaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check();
    }

    public function rules(): array
    {
        return [
            'product_id'          => ['required', 'integer', 'exists:products,id'],
            'supplier_id'         => ['required', 'integer', 'exists:suppliers,id'],
            'shop_id'             => ['nullable', 'integer', 'exists:shops,id'],
            'from_date'           => ['required', 'date_format:Y-m-d'],
            'to_date'             => ['required', 'date_format:Y-m-d', 'after_or_equal:from_date'],
            'payment_mode'        => ['nullable', 'in:partial,full'],
            'amount'              => ['required', 'numeric', 'min:0.01', 'multiple_of:0.01'],
            'payment_date'        => ['required', 'date_format:Y-m-d'],
            'payment_method'      => ['required', 'string', Rule::in(ConsolidatedProductIncomePaymentService::ALLOWED_METHODS)],
            'reference_no'        => ['nullable', 'string', 'max:100'],
            'note'                => ['nullable', 'string', 'max:1000'],
            'receipt'             => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png,webp'],
            'payment_request_key' => ['nullable', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'supplier_id.required'    => __('consolidated_product_quantity.payment.supplier_required'),
            'supplier_id.exists'      => __('consolidated_product_quantity.payment.supplier_invalid'),
            'amount.required'         => __('consolidated_product_quantity.payment.amount_required'),
            'amount.min'              => __('consolidated_product_quantity.payment.amount_min'),
            'payment_date.required'   => __('consolidated_product_quantity.payment.date_required'),
            'payment_method.required' => __('consolidated_product_quantity.payment.method_required'),
        ];
    }
}
