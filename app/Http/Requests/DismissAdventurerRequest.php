<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class DismissAdventurerRequest extends FormRequest
{
    public function rules(): array
    {
        return ['confirmation' => ['required', 'string', 'in:DISMISS']];
    }
}
