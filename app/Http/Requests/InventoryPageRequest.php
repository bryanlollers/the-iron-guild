<?php

namespace App\Http\Requests;

class InventoryPageRequest extends RosterPageRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'location' => ['sometimes', 'required', 'in:stash,equipped'],
            'slot' => ['sometimes', 'required', 'in:weapon,body,charm'],
            'class_code' => ['sometimes', 'required', 'in:warrior,ranger,mage,cleric'],
            'rarity' => ['sometimes', 'required', 'in:common,uncommon,rare,epic,legendary'],
            'adventurer_id' => ['sometimes', 'bail', 'required', 'prohibited_unless:location,stash', 'integer', 'min:1'],
        ];
    }
}
