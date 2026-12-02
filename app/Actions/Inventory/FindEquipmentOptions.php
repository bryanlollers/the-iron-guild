<?php

namespace App\Actions\Inventory;

use App\Game\Inventory\EquipmentStats;
use App\Game\Inventory\EquipmentType;
use App\Models\Guild;
use App\Models\InventoryItem;

final class FindEquipmentOptions
{
    private const PAGE_SIZE = 4;

    public function __construct(private ChangeEquipment $equipment) {}

    public function handle(Guild $guild, string $adventurerId, string $slot, int $page): array
    {
        $adventurer = $guild->adventurers()->with('equipment.definition')->findOrFail($adventurerId);
        $eligibleTypes = array_filter(EquipmentType::cases(), static fn (EquipmentType $type): bool => in_array($adventurer->class_code, $type->classes(), true));
        // One representative row per item code, carrying the stashed quantity.
        $items = $guild->inventoryItems()->whereNull('equipped_adventurer_id')
            ->where('slot', $slot)
            ->whereHas('definition', static fn ($definition) => $definition->whereIn('equipment_type', array_column($eligibleTypes, 'value')))
            ->with('definition')->groupBy('item_code', 'slot')
            ->selectRaw('MIN(id) AS id, item_code, slot, COUNT(*) AS quantity')->get()->all();

        $power = $adventurer->combatPower();
        foreach ($items as $item) {
            $item->setAttribute('combat_power_preview', $this->equipment->previewStashItem($adventurer, $item, $power));
        }
        $rarities = array_flip(EquipmentStats::rarities());
        usort($items, static function (InventoryItem $a, InventoryItem $b) use ($rarities): int {
            $gain = ($b->combat_power_preview['delta'] ?? PHP_INT_MIN) <=> ($a->combat_power_preview['delta'] ?? PHP_INT_MIN);
            $level = $b->definition->itemLevel() <=> $a->definition->itemLevel();
            $rarity = $rarities[$b->definition->effectiveRarity()] <=> $rarities[$a->definition->effectiveRarity()];

            return $gain ?: $level ?: $rarity ?: ($a->definition->name <=> $b->definition->name) ?: ($a->id <=> $b->id);
        });
        $offset = ($page - 1) * self::PAGE_SIZE;
        $results = array_slice($items, $offset, self::PAGE_SIZE);

        return ['items' => $results, 'next_page' => $offset + self::PAGE_SIZE < count($items) ? $page + 1 : null];
    }
}
