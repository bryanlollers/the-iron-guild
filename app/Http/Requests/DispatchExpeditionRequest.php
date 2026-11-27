<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DispatchExpeditionRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $key = $this->header('Idempotency-Key');
        $this->merge(['dispatch_key' => $key === null ? null : strtolower($key)]);
    }

    public function rules(): array
    {
        return [
            'party_id' => ['bail', 'required', 'string', 'regex:/^[1-9][0-9]*$/D', 'integer'],
            'quest_code' => ['required', 'string', 'max:40', 'regex:/^[a-z0-9-]+$/D'],
            'swap_lanes' => ['sometimes', 'boolean'],
            'dispatch_key' => ['required', 'uuid'],
        ];
    }
}
