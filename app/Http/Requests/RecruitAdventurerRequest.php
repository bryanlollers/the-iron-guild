<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class RecruitAdventurerRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'offer_id' => ['bail', 'required', 'string', 'regex:/^[1-9][0-9]*$/D', 'integer'],
            'name' => ['required', 'string', 'max:60', 'regex:/\A(?:\p{L}\p{M}*| )+\z/u'],
        ];
    }

    public function messages(): array
    {
        return ['name.regex' => 'Adventurer names can only contain letters and spaces.'];
    }
}
