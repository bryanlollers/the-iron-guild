<?php

namespace App\Http\Requests;

use App\Game\Inventory\EquipmentSlot;
use App\Game\Inventory\EquipmentStats;
use App\Game\Roster\AdventurerClass;
use Illuminate\Validation\Rule;

class InventoryPageRequest extends RosterPageRequest
{
    public function rules(): array
    {
        return parent::rules() + [
            'location' => ['sometimes', 'required', 'in:stash,equipped'],
            'slot' => ['sometimes', 'required', Rule::enum(EquipmentSlot::class)],
            'class_code' => ['sometimes', 'required', Rule::enum(AdventurerClass::class)],
            'rarity' => ['sometimes', 'required', Rule::in(EquipmentStats::rarities())],
            'adventurer_id' => ['sometimes', 'bail', 'required', 'prohibited_unless:location,stash', 'integer', 'min:1'],
        ];
    }
}
