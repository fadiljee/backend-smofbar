<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreEvaluationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'evaluation_period_id' => ['required', 'integer', 'exists:evaluation_periods,id'],
            'access' => ['required', 'integer', 'between:1,5'],
            'display' => ['required', 'integer', 'between:1,5'],
            'ease' => ['required', 'integer', 'between:1,5'],
            'editing' => ['required', 'integer', 'between:1,5'],
            'features' => ['required', 'integer', 'between:1,5'],
            'comment' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
