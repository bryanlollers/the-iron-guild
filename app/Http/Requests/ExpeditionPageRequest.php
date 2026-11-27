<?php

namespace App\Http\Requests;

use App\Models\Expedition;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ExpeditionPageRequest extends RosterPageRequest
{
    public function rules(): array
    {
        return parent::rules() + ['status' => ['sometimes', 'required', Rule::in([Expedition::PENDING, Expedition::COMPLETED])]];
    }

    public function orderColumn(): string
    {
        return $this->input('status') === Expedition::COMPLETED ? 'completion_order' : 'started_at';
    }

    protected function validCursorFields(array $fields): bool
    {
        return parent::validCursorFields($fields)
            && Validator::make($fields, [$this->orderColumn() => ['required', 'date_format:Y-m-d H:i:s.u,Y-m-d H:i:s']])->passes();
    }
}
