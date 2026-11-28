<?php

namespace App\Actions\Inventory;

use App\Game\Guild\GuildConflict;
use App\Game\Inventory\EquipmentSalvage;
use App\Models\Guild;
use App\Models\InventoryItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SalvageEquipment
{
    /** @return array{materials: list<array{code: string, name: string, quantity: int}>} */
    public function preview(Guild $guild, string $id): array
    {
        $item = $guild->inventoryItems()->with('definition')->findOrFail($id);

        $this->ensureStashed($item);

        return ['materials' => [EquipmentSalvage::reward($item)]];
    }

    /** @return array{materials: list<array{code: string, name: string, quantity: int}>} */
    public function handle(Guild $guild, string $id, ?string $confirmation): array
    {
        return DB::transaction(function () use ($guild, $id, $confirmation): array {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->id);
            $item = $guild->inventoryItems()->with('definition')->lockForUpdate()->findOrFail($id);
            $this->ensureStashed($item);
            if (in_array($item->definition->effectiveRarity(), ['epic', 'legendary'], true) && $confirmation !== 'SALVAGE') {
                throw ValidationException::withMessages(['confirmation' => 'Type SALVAGE to confirm.']);
            }
            $material = EquipmentSalvage::reward($item);
            $item->delete();

            $key = ['guild_id' => $guild->id, 'material_code' => $material['code']];
            $stock = DB::table('guild_materials')->where($key)->value('quantity') ?? 0;
            DB::table('guild_materials')->updateOrInsert($key, ['quantity' => $stock + $material['quantity']]);

            return ['materials' => [$material]];
        }, 3);
    }

    private function ensureStashed(InventoryItem $item): void
    {
        if ($item->equipped_adventurer_id !== null) {
            throw new GuildConflict('item_equipped', 'Unequip this item before salvaging it.');
        }
    }
}
