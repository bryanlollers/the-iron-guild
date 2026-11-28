<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ExchangeSiegeSigilsRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['request_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            'item_code' => ['required', 'string', 'max:40'],
            'request_key' => ['required', 'uuid'],
        ];
    }
}
