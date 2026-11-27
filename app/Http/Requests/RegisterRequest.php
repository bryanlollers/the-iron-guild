<?php

namespace App\Http\Requests;

class RegisterRequest extends LoginRequest
{
    public function rules(): array
    {
        $rules = parent::rules();
        $rules['display_name'] = ['required', 'string', 'max:60'];
        $rules['guild_name'] = ['required', 'string', 'max:60'];
        $rules['email'][] = 'unique:users,email';
        $rules['password'][] = 'confirmed';
        $rules['password'][] = function (string $attribute, string $value, \Closure $fail): void {
            if (strlen($value) < 12) {
                $fail('Enter a password of at least 12 UTF-8 bytes.');
            }
        };

        return $rules;
    }
}
