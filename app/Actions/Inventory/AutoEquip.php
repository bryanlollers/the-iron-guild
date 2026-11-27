<?php

namespace App\Actions\Inventory;

use App\Models\Adventurer;
use App\Models\Guild;
use App\Models\InventoryItem;
use Illuminate\Support\Facades\DB;

final class AutoEquip
{
    public function __construct(private ChangeEquipment $equipment) {}

    public function preview(Guild $guild): array
    {
        return $this->allocate($guild, apply: false);
    }

    public function handle(Guild $guild): array
    {
        return DB::transaction(function () use ($guild): array {
            return $this->allocate(Guild::query()->lockForUpdate()->findOrFail($guild->id), apply: true);
        }, 3);
    }

    /**
     * @return array{equipped: int, adventurers: list<array{id: string, name: string, unequipped_cp: int, cp_gain: int, items: list<array{slot: string, name: string, rarity: string, cp_gain: int, replaced: list<string>}>}>}
     */
    private function allocate(Guild $guild, bool $apply): array
    {
        $members = $guild->adventurers()->whereDoesntHave('parties', fn ($query) => $query->has('pendingExpeditions'))
            ->with('equipment.definition')->orderBy('id')->get()
            ->map(static fn (Adventurer $member): array => [
                'member' => $member,
                'unequipped_cp' => $member->combatPower(equipment: collect()),
            ])
            ->sortByDesc('unequipped_cp');
        $stash = $guild->inventoryItems()->whereNull('equipped_adventurer_id')
            ->with('definition')->orderBy('id')->get()
            ->groupBy([
                static fn (InventoryItem $item): string => $item->equipmentSlot(),
                static fn (InventoryItem $item): string => $item->item_code.':'.$item->minimumLevel(),
            ]);

        $plan = ['equipped' => 0, 'adventurers' => []];
        foreach ($members as ['member' => $member, 'unequipped_cp' => $unequippedPower]) {
            $power = $startingPower = $member->combatPower();
            $items = [];
            foreach (['weapon', 'body', 'charm'] as $slot) {
                $slotStash = $stash->get($slot);
                if ($slotStash === null) {
                    continue;
                }

                $bestGroup = null;
                $bestPreview = null;
                foreach ($slotStash as $group) {
                    $preview = $this->equipment->previewStashItem($member, $group->first(), $power);
                    if ($preview !== null && $preview['delta'] > ($bestPreview['delta'] ?? 0)) {
                        $bestGroup = $group;
                        $bestPreview = $preview;
                    }
                }
                if ($bestGroup === null) {
                    continue;
                }

                $item = $bestGroup->shift();
                if ($bestGroup->isEmpty()) {
                    $slotStash->forget($item->item_code.':'.$item->minimumLevel());
                }
                $replaced = $member->equipment->filter(static fn (InventoryItem $equipped): bool => $equipped->equipmentSlot() === $slot);
                foreach ($replaced as $previous) {
                    if ($apply) {
                        $previous->equipped_adventurer_id = null;
                        $previous->save();
                    }
                    $key = $previous->item_code.':'.$previous->minimumLevel();
                    $slotStash->put($key, $slotStash->get($key, collect())->push($previous));
                }
                if ($apply) {
                    $item->equipped_adventurer_id = $member->id;
                    $item->save();
                }
                $member->setRelation('equipment', $member->equipment->diff($replaced)->push($item));
                $power = $bestPreview['combat_power'];
                $items[] = [
                    'slot' => $slot, 'name' => $item->definition->name, 'rarity' => $item->definition->effectiveRarity(),
                    'cp_gain' => $bestPreview['delta'],
                    'replaced' => $replaced->map(static fn (InventoryItem $previous): string => $previous->definition->name)->values()->all(),
                ];
            }
            $plan['equipped'] += count($items);
            $plan['adventurers'][] = [
                'id' => (string) $member->id, 'name' => $member->name,
                'unequipped_cp' => $unequippedPower, 'cp_gain' => $power - $startingPower, 'items' => $items,
            ];
        }

        return $plan;
    }
}
