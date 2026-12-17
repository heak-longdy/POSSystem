<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class AppSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check();
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('key') && is_scalar($this->input('key'))) {
            $this->merge([
                'key' => trim((string) $this->input('key')),
            ]);
        }
    }

    public function rules(): array
    {
        $id = $this->route('id');

        return [
            'key' => [
                'required',
                'string',
                'max:191',
                Rule::unique('app_settings', 'key')->ignore($id),
            ],
            'value' => ['nullable', 'string'],
            'status' => ['required', 'integer', 'in:1,2'],
        ];
    }

    public function messages(): array
    {
        return [
            'key.required' => __('app_setting.validation.key_required'),
            'key.string' => __('app_setting.validation.key_string'),
            'key.max' => __('app_setting.validation.key_max'),
            'key.unique' => __('app_setting.validation.key_unique'),
            'value.string' => __('app_setting.validation.value_string'),
            'status.required' => __('app_setting.validation.status_required'),
            'status.integer' => __('app_setting.validation.status_required'),
            'status.in' => __('app_setting.validation.status_required'),
        ];
    }
}
