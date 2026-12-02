<?php

namespace App\Http\Requests;

use App\Game\Combat\FormationType;
use App\Game\Roster\PartyKind;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SavePartyRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'kind' => ['sometimes', Rule::enum(PartyKind::class)],
            'formation_type' => ['sometimes', 'required', Rule::enum(FormationType::class)],
            'second_formation_type' => ['sometimes', 'required', Rule::enum(FormationType::class)],
            'first_party_size' => ['required_with:second_formation_type', 'integer', 'between:0,4'],
            'member_ids' => ['required_without:siege_parties', 'array', 'list', 'min:1', 'max:8'],
            'member_ids.*' => ['bail', 'required', 'string', 'regex:/^[1-9][0-9]*$/D', 'integer', 'distinct:strict'],
            'siege_parties' => ['required_if:kind,siege', 'prohibits:member_ids,formation_type,second_formation_type,first_party_size', 'array', 'list', 'size:6'],
            'siege_parties.*' => ['required', 'array:member_ids,formation_type'],
            'siege_parties.*.formation_type' => ['required', Rule::enum(FormationType::class)],
            'siege_parties.*.member_ids' => ['present', 'array', 'list', 'max:4'],
            'siege_parties.*.member_ids.*' => ['bail', 'required', 'string', 'regex:/^[1-9][0-9]*$/D', 'integer', 'distinct:strict'],
        ];
    }
}
