<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class EquipItemRequest extends FormRequest
{
    public function rules(): array
    {
        return ['item_id' => ['bail', 'required', 'string', 'regex:/^[1-9][0-9]*$/D', 'integer']];
    }
}
