<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class WorkshopBoardRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            // Levels above the guild's forge cap are clamped to it by the board.
            'level' => ['sometimes', 'required', 'integer', 'min:1'],
            'ready' => ['sometimes', 'boolean'],
        ];
    }

    public function level(): ?int
    {
        $level = $this->validated('level');

        return $level === null ? null : (int) $level;
    }

    public function readyOnly(): bool
    {
        return (bool) ($this->validated('ready') ?? false);
    }
}
