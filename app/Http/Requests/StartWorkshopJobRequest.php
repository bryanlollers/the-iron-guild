<?php

namespace App\Http\Requests;

use App\Game\Inventory\WorkshopCatalog;
use App\Game\Roster\Progression;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StartWorkshopJobRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['request_key' => $this->header('Idempotency-Key')]);
    }

    public function rules(): array
    {
        return [
            'request_key' => ['required', 'uuid'],
            'kind' => ['required', 'in:process,forge'],
            'material' => ['exclude_unless:kind,process', 'required', 'string', Rule::in(array_keys(WorkshopCatalog::processing()))],
            'quantity' => ['exclude_unless:kind,process', 'required', 'integer', Rule::in(WorkshopCatalog::BATCH_SIZES)],
            'item_level' => ['exclude_unless:kind,forge', 'required', 'integer', 'between:1,'.Progression::MAX_LEVEL],
            'recipe' => ['exclude_unless:kind,forge', 'required', 'string', 'max:40'],
        ];
    }
}
