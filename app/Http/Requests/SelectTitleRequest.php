<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SelectTitleRequest extends FormRequest
{
    public function rules(): array
    {
        return ['code' => ['present', 'nullable', 'string', 'max:64']];
    }
}
