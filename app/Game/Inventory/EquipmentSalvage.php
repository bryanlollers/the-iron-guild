<?php

namespace App\Game\Inventory;

use App\Models\InventoryItem;

final class EquipmentSalvage
{
    /** @return array{code: string, name: string, quantity: int} */
    public static function reward(InventoryItem $item): array
    {
        $type = $item->definition->equipment_type
            ?? ($item->slot === EquipmentSlot::Accessory->value ? EquipmentType::Charm : EquipmentType::Sword);
        $quantity = match ($item->definition->effectiveRarity()) {
            'common', 'uncommon' => 1,
            'rare', 'epic' => 2,
            'legendary' => 3,
        };

        return [...WorkshopCatalog::salvageMaterial($item->definition->itemLevel(), $type, $item->item_code), 'quantity' => $quantity];
    }
}
