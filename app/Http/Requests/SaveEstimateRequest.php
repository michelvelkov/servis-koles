<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SaveEstimateRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'estimate_revision' => ['required', 'integer', 'min:0'],
            'diagnosis' => ['required', 'string', 'max:2000'],
            'intent' => ['required', 'in:save,submit'],
            'items' => ['required', 'array', 'list', 'min:1', 'max:12'],
            'items.*.kind' => ['required', 'in:labor,material'],
            'items.*.description' => ['required', 'string', 'max:160'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.price' => ['required', 'regex:/^\d{1,5}(?:[,.]\d{1,2})?$/D'],
        ];
    }
}
