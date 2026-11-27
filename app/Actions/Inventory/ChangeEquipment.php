<?php

namespace App\Actions\Inventory;

use App\Game\Guild\GuildConflict;
use App\Models\Adventurer;
use App\Models\Guild;
use App\Models\InventoryItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeEquipment
{
    /** @return array{unequipped: int, locked: int} */
    public function unequipAll(Guild $guild): array
    {
        return DB::transaction(function () use ($guild): array {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->id);
            $away = $guild->adventurers()->whereHas('parties', fn ($query) => $query->has('pendingExpeditions'))
                ->select('adventurers.id');
            $equipped = $guild->inventoryItems()->whereNotNull('equipped_adventurer_id');
            $locked = (clone $equipped)->whereIn('equipped_adventurer_id', $away)->count();
            $unequipped = $equipped->whereNotIn('equipped_adventurer_id', $away)->update(['equipped_adventurer_id' => null]);

            return ['unequipped' => $unequipped, 'locked' => $locked];
        }, 3);
    }

    public function handle(Guild $guild, string $adventurerId, string $slot, ?string $itemId): Adventurer
    {
        if (! in_array($slot, ['weapon', 'body', 'charm'], true)) {
            throw ValidationException::withMessages(['slot' => 'Choose a weapon, armor, or accessory slot.']);
        }

        return DB::transaction(function () use ($guild, $adventurerId, $slot, $itemId): Adventurer {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->id);
            $adventurer = $guild->adventurers()->findOrFail($adventurerId);

            if ($adventurer->parties()->has('pendingExpeditions')->exists()) {
                throw new GuildConflict('adventurer_busy', 'Equipment is locked while the adventurer is away.');
            }

            $slotItems = $adventurer->equipment()->whereIn('slot', $slot === 'charm' ? ['charm', 'accessory'] : [$slot]);
            if ($itemId === null) {
                $slotItems->update(['equipped_adventurer_id' => null]);

                return $adventurer->load('equipment.definition');
            }

            $item = $guild->inventoryItems()->with('definition')->lockForUpdate()->findOrFail($itemId);
            $this->validateItem($adventurer, $item, $slot);

            if ($item->equipped_adventurer_id === $adventurer->id) {
                return $adventurer->load('equipment.definition');
            }
            if ($item->equipped_adventurer_id !== null) {
                throw new GuildConflict('item_equipped', 'That item is already equipped by another adventurer.');
            }

            // Clear the previous item before assigning the replacement to the unique slot.
            $slotItems->update(['equipped_adventurer_id' => null]);
            $item->equipped_adventurer_id = $adventurer->id;
            $item->save();

            return $adventurer->load('equipment.definition');
        }, 3);
    }

    public function preview(Guild $guild, string $adventurerId, string $slot, string $itemId, bool $includeStats = false): array
    {
        $adventurer = $guild->adventurers()->with('equipment.definition')->findOrFail($adventurerId);
        $item = $guild->inventoryItems()->with('definition')->whereNull('equipped_adventurer_id')->findOrFail($itemId);
        $this->validateItem($adventurer, $item, $slot);

        $current = $adventurer->combatProfile();
        $equipment = $this->projectedLoadout($adventurer, $item);
        $profile = $adventurer->combatProfile($equipment->map(static fn (InventoryItem $equipped): array => $equipped->definition->combatBonuses())->all());
        $power = $adventurer->combatPower($profile, $equipment);
        $preview = ['combat_power' => $power, 'delta' => $power - $adventurer->combatPower($current)];
        if ($includeStats) {
            $preview['stat_changes'] = [];
            foreach ($profile['derived'] as $stat => $value) {
                $before = $current['derived'][$stat] ?? null;
                if ($before !== null && $value !== null && $before !== $value) {
                    $preview['stat_changes'][$stat] = ['before' => $before, 'after' => $value];
                }
            }
        }

        return $preview;
    }

    public function previewStashItem(Adventurer $adventurer, InventoryItem $item, int $currentPower): ?array
    {
        if (! $this->supportsClass($adventurer, $item) || $adventurer->level() < $item->minimumLevel()) {
            return null;
        }

        $power = $adventurer->combatPower(equipment: $this->projectedLoadout($adventurer, $item));

        return ['combat_power' => $power, 'delta' => $power - $currentPower];
    }

    /** @return Collection<int, InventoryItem> */
    private function projectedLoadout(Adventurer $adventurer, InventoryItem $item): Collection
    {
        $slot = $item->equipmentSlot();

        return $adventurer->equipment
            ->reject(static fn (InventoryItem $equipped): bool => $equipped->equipmentSlot() === $slot)
            ->push($item);
    }

    private function validateItem(Adventurer $adventurer, InventoryItem $item, string $slot): void
    {
        if ($item->equipmentSlot() !== $slot || ! $this->supportsClass($adventurer, $item)) {
            throw ValidationException::withMessages(['item_id' => 'That item is incompatible with this class or slot.']);
        }

        if ($adventurer->level() < $item->minimumLevel()) {
            throw ValidationException::withMessages(['item_id' => 'This equipment requires adventurer level '.$item->minimumLevel().'.']);
        }
    }

    private function supportsClass(Adventurer $adventurer, InventoryItem $item): bool
    {
        return in_array($adventurer->class_code, $item->definition->equipment_type?->classes() ?? [], true);
    }
}
