<?php

namespace App\Http\Requests;

class ResetPasswordRequest extends LoginRequest
{
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'token' => ['required', 'string', 'max:255'],
            'password' => $this->newPasswordRules(),
        ];
    }
}
