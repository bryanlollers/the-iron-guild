<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SalvageEquipmentRequest extends FormRequest
{
    public function rules(): array
    {
        return ['confirmation' => ['nullable', 'string']];
    }
}
