<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

class LoginRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('email'))) {
            $this->merge(['email' => Str::lower(trim($this->input('email')))]);
        }
    }

    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => $this->passwordRules(),
        ];
    }

    protected function passwordRules(): array
    {
        return ['bail', 'required', 'string', 'max:72', function (string $attribute, string $value, \Closure $fail): void {
            if (strlen($value) > 72 || str_contains($value, "\0")) {
                $fail('Enter a password of at most 72 UTF-8 bytes without null characters.');
            }
        }];
    }

    protected function newPasswordRules(): array
    {
        return [...$this->passwordRules(), 'confirmed', function (string $attribute, string $value, \Closure $fail): void {
            if (strlen($value) < 12) {
                $fail('Enter a password of at least 12 UTF-8 bytes.');
            }
        }];
    }
}
