<?php

namespace App\Http\Requests;

use App\Game\Combat\FormationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePartyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'kind' => ['sometimes', 'in:quest,raid'],
            'formation_type' => ['sometimes', 'required', Rule::enum(FormationType::class)],
            'second_formation_type' => ['sometimes', 'required', Rule::enum(FormationType::class)],
            'first_party_size' => ['required_with:second_formation_type', 'integer', 'between:0,4'],
            'member_ids' => ['required', 'array', 'list', 'min:1', 'max:8'],
            'member_ids.*' => ['bail', 'required', 'string', 'regex:/^[1-9][0-9]*$/D', 'integer', 'distinct:strict'],
        ];
    }
}
