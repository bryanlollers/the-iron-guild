<?php

namespace App\Http\Requests;

use App\Actions\Expeditions\ListExpeditions;
use App\Models\Expedition;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

class ExpeditionPageRequest extends RosterPageRequest
{
    public function rules(): array
    {
        return parent::rules() + ['status' => ['sometimes', 'required', Rule::in([Expedition::PENDING, Expedition::COMPLETED])]];
    }

    protected function validCursorFields(array $fields): bool
    {
        $status = $this->input('status');
        $orderColumn = ListExpeditions::orderColumn(is_string($status) ? $status : null);

        return parent::validCursorFields($fields)
            && Validator::make($fields, [$orderColumn => ['required', 'date_format:Y-m-d H:i:s.u,Y-m-d H:i:s']])->passes();
    }
}
