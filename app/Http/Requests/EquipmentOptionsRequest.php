<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EquipmentOptionsRequest extends FormRequest
{
    public function rules(): array
    {
        return ['page' => ['sometimes', 'required', 'integer', 'between:1,1000000']];
    }

    public function pageNumber(): int
    {
        return (int) ($this->validated('page') ?? 1);
    }
}
