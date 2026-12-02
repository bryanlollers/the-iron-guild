<?php

namespace App\Http\Requests;

use App\Game\Roster\PartyKind;
use Illuminate\Validation\Rule;

class PartyPageRequest extends RosterPageRequest
{
    public function rules(): array
    {
        return parent::rules() + ['kind' => ['sometimes', Rule::enum(PartyKind::class)]];
    }

    public function kind(): PartyKind
    {
        return PartyKind::from($this->validated('kind') ?? PartyKind::Quest->value);
    }
}
