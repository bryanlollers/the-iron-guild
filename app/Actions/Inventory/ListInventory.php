<?php

namespace App\Actions\Inventory;

use App\Game\Inventory\EquipmentType;
use App\Game\Roster\AdventurerClass;
use App\Models\Guild;
use App\Models\ItemDefinition;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Facades\DB;

final class ListInventory
{
    public function __construct(private ChangeEquipment $equipment) {}

    /**
     * Without an adventurer, items sort by item level and rarity. With one, the stash is listed in stable order
     * with each item's Combat Power change for that adventurer.
     *
     * @param  array{location?: string|null, slot?: string|null, class_code?: string|null, rarity?: string|null, adventurer_id?: string|int|null}  $filters
     */
    public function handle(Guild $guild, array $filters, int $pageSize, ?Cursor $cursor): CursorPaginator
    {
        $query = $guild->inventoryItems()->with(['definition', 'wearer:id,name']);
        match ($filters['location'] ?? null) {
            'stash' => $query->whereNull('equipped_adventurer_id'),
            'equipped' => $query->whereNotNull('equipped_adventurer_id'),
            default => null,
        };
        if (($slot = $filters['slot'] ?? null) !== null) {
            $query->where('slot', $slot);
        }
        if (($classCode = $filters['class_code'] ?? null) !== null) {
            $class = AdventurerClass::from($classCode);
            $types = array_filter(EquipmentType::cases(), static fn (EquipmentType $type): bool => in_array($class, $type->classes(), true));
            $query->whereHas('definition', static fn ($definition) => $definition->whereIn('equipment_type', array_column($types, 'value')));
        }
        [$effectiveRarity, $bindings] = ItemDefinition::effectiveRaritySql();
        if (($rarity = $filters['rarity'] ?? null) !== null) {
            $query->whereHas('definition', static fn ($definition) => $definition->whereRaw("$effectiveRarity = ?", [...$bindings, $rarity]));
        }
        $adventurerId = $filters['adventurer_id'] ?? null;
        if ($adventurerId === null) {
            $catalogOrder = DB::table('item_definitions')->select('code')
                ->selectRaw('COALESCE(item_level, minimum_level) AS sort_item_level')
                ->selectRaw("CASE $effectiveRarity
                    WHEN 'legendary' THEN 5
                    WHEN 'epic' THEN 4
                    WHEN 'rare' THEN 3
                    WHEN 'uncommon' THEN 2
                    ELSE 1
                END AS sort_rarity", $bindings);
            $query->joinSub($catalogOrder, 'inventory_catalog', 'inventory_catalog.code', '=', 'inventory_items.item_code')
                ->select('inventory_items.*', 'sort_item_level', 'sort_rarity')
                ->orderByDesc('sort_item_level')->orderByDesc('sort_rarity');
        }
        $page = $query->orderBy('id')->cursorPaginate($pageSize, cursor: $cursor);
        if ($adventurerId !== null) {
            $adventurer = $guild->adventurers()->with('equipment.definition')->findOrFail($adventurerId);
            $currentPower = $adventurer->combatPower();
            foreach ($page->items() as $item) {
                $item->setAttribute('combat_power_preview', $this->equipment->previewStashItem($adventurer, $item, $currentPower));
            }
        }

        return $page;
    }
}
