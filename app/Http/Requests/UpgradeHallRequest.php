<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpgradeHallRequest extends FormRequest
{
    public function rules(): array
    {
        return ['target_level' => ['required', 'integer', 'min:1']];
    }

    public function targetLevel(): int
    {
        return (int) $this->validated('target_level');
    }
}
