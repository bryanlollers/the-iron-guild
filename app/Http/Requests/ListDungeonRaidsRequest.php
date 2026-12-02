<?php

namespace App\Http\Requests;

use App\Game\DungeonMode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ListDungeonRaidsRequest extends FormRequest
{
    public function rules(): array
    {
        return ['mode' => ['sometimes', 'required', Rule::enum(DungeonMode::class)]];
    }

    public function mode(): DungeonMode
    {
        return DungeonMode::from($this->validated('mode') ?? DungeonMode::Normal->value);
    }
}
