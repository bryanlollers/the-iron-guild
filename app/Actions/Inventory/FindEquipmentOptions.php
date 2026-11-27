<?php

namespace App\Actions\Inventory;

use App\Game\Inventory\EquipmentType;
use App\Models\Guild;
use App\Models\InventoryItem;

final class FindEquipmentOptions
{
    private const PAGE_SIZE = 4;

    private const RARITIES = ['common' => 0, 'uncommon' => 1, 'rare' => 2, 'epic' => 3, 'legendary' => 4];

    public function __construct(private ChangeEquipment $equipment) {}

    public function handle(Guild $guild, string $adventurerId, string $slot, int $page): array
    {
        $adventurer = $guild->adventurers()->with('equipment.definition')->findOrFail($adventurerId);
        $eligibleTypes = array_filter(EquipmentType::cases(), static fn (EquipmentType $type): bool => in_array($adventurer->class_code, $type->classes(), true));
        $rows = $guild->inventoryItems()->whereNull('equipped_adventurer_id')
            ->whereIn('slot', $slot === 'charm' ? ['charm', 'accessory'] : [$slot])
            ->whereHas('definition', static fn ($definition) => $definition->whereIn('equipment_type', array_column($eligibleTypes, 'value')))
            ->with('definition')->groupBy('item_code', 'slot', 'legacy_eligibility')
            ->selectRaw('MIN(id) AS id, item_code, slot, legacy_eligibility, COUNT(*) AS quantity')->get();

        $groups = [];
        foreach ($rows as $item) {
            $key = $item->item_code.':'.$item->minimumLevel();
            $existing = $groups[$key] ?? null;
            $representative = $existing === null || $item->id < $existing->id ? $item : $existing;
            $representative->quantity = (int) $item->quantity + (int) ($existing?->quantity ?? 0);
            $groups[$key] = $representative;
        }

        $power = $adventurer->combatPower();
        foreach ($groups as $item) {
            $item->setAttribute('combat_power_preview', $this->equipment->previewStashItem($adventurer, $item, $power));
        }
        $items = array_values($groups);
        usort($items, static function (InventoryItem $a, InventoryItem $b): int {
            $gain = ($b->combat_power_preview['delta'] ?? PHP_INT_MIN) <=> ($a->combat_power_preview['delta'] ?? PHP_INT_MIN);
            $level = $b->definition->itemLevel() <=> $a->definition->itemLevel();
            $rarity = self::RARITIES[$b->definition->effectiveRarity()] <=> self::RARITIES[$a->definition->effectiveRarity()];

            return $gain ?: $level ?: $rarity ?: ($a->definition->name <=> $b->definition->name) ?: ($a->id <=> $b->id);
        });
        $offset = ($page - 1) * self::PAGE_SIZE;
        $results = array_slice($items, $offset, self::PAGE_SIZE);

        return ['items' => $results, 'next_page' => $offset + self::PAGE_SIZE < count($items) ? $page + 1 : null];
    }
}
