<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class MaterialSourcesRequest extends FormRequest
{
    public function rules(): array
    {
        return ['material' => ['required', 'string', 'max:80']];
    }
}
