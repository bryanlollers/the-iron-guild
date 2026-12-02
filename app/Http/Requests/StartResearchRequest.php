<?php

namespace App\Http\Requests;

use App\Game\Guild\ResearchCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StartResearchRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', Rule::in(array_keys(ResearchCatalog::PROJECTS))],
            'rank' => ['required', 'integer', 'between:1,'.ResearchCatalog::maxRank()],
        ];
    }

    public function rank(): int
    {
        return (int) $this->validated('rank');
    }
}
