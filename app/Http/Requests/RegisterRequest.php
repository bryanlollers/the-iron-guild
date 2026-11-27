<?php

namespace App\Http\Requests;

class RegisterRequest extends LoginRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $nameRules = ['required', 'string', 'max:60', 'regex:/\A(?:\p{L}\p{M}*|\p{Nd}| )+\z/u'];
        $rules['display_name'] = $nameRules;
        $rules['guild_name'] = $nameRules;
        $rules['email'][] = 'unique:users,email';
        $rules['password'] = $this->newPasswordRules();

        return $rules;
    }

    public function messages(): array
    {
        return [
            'display_name.regex' => 'Your name can contain only letters, numbers, and spaces.',
            'guild_name.regex' => 'Your guild name can contain only letters, numbers, and spaces.',
        ];
    }
}
