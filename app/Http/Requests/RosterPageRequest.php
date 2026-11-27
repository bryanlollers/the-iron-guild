<?php

namespace App\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Pagination\Cursor;

class RosterPageRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'per_page' => ['sometimes', 'required', 'integer', 'between:1,100'],
            'cursor' => ['sometimes', 'bail', 'required', 'string', 'max:128', function (string $attribute, string $value, Closure $fail): void {
                if ($this->decodeCursor($value) === null) {
                    $fail('The cursor is invalid.');
                }
            }],
        ];
    }

    public function pageSize(): int
    {
        return (int) ($this->validated('per_page') ?? 20);
    }

    public function pageCursor(): ?Cursor
    {
        return $this->decodeCursor($this->validated('cursor'));
    }

    private function decodeCursor(?string $value): ?Cursor
    {
        $cursor = Cursor::fromEncoded($value);
        $fields = $cursor?->toArray() ?? [];

        return $this->validCursorFields($fields) ? $cursor : null;
    }

    protected function validCursorFields(array $fields): bool
    {
        return is_int($fields['id'] ?? null) && $fields['id'] > 0 && ($fields['_pointsToNextItems'] ?? null) === true;
    }
}
