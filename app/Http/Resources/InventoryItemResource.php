<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class InventoryItemResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $type = $this->definition->equipment_type;

        return [
            'id' => (string) $this->id,
            'item_code' => $this->item_code,
            ...$this->definition->equipmentDetails((bool) $this->legacy_eligibility),
            'slot' => $this->resource->equipmentSlot(),
            'equipment_type' => $type?->value,
            'bonuses' => $this->resource->bonuses(),
            'combat_power_preview' => $this->whenHas('combat_power_preview'),
            'quantity' => $this->whenHas('quantity', fn (): int => (int) $this->quantity),
            'equipped_adventurer_id' => $this->equipped_adventurer_id === null ? null : (string) $this->equipped_adventurer_id,
            'equipped_adventurer_name' => $this->whenLoaded('wearer', fn (): string => $this->wearer->name),
        ];
    }
}
