<?php

namespace App\Http\Requests;

use App\Game\Inventory\EquipmentSlot;
use App\Game\Inventory\EquipmentStats;
use App\Game\Inventory\SiegeEquipment;
use App\Game\Roster\AdventurerClass;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class GearSourcesRequest extends FormRequest
{
    public function rules(): array
    {
        return [
            'level' => [
                'required',
                'integer',
                'between:1,'.max(
                    EquipmentStats::MAX_RAID_ITEM_LEVEL,
                    SiegeEquipment::ITEM_LEVEL
                ),
            ],
            'slot' => ['sometimes', 'required', Rule::enum(EquipmentSlot::class)],
            'class_code' => ['sometimes', 'required', Rule::enum(AdventurerClass::class)],
            'rarity' => ['sometimes', 'required', Rule::in(EquipmentStats::rarities())],
        ];
    }

    public function level(): int
    {
        return (int) $this->validated('level');
    }
}
