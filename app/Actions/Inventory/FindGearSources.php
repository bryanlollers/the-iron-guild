<?php

namespace App\Actions\Inventory;

use App\Game\Combat\CombatResult;
use App\Game\Guild\GuildHall;
use App\Game\Inventory\EquipmentStats;
use App\Game\Inventory\WorkshopCatalog;
use App\Game\Roster\Progression;
use App\Models\Expedition;
use App\Models\Guild;
use App\Models\ItemDefinition;
use App\Models\Quest;

final class FindGearSources
{
    public function handle(Guild $guild, int $level, ?string $slot, ?string $class, ?string $rarity): array
    {
        $match = static fn (array $item): bool => $item['item_level'] === $level
            && ($slot === null || $slot === $item['slot'])
            && ($class === null || in_array($class, $item['allowed_classes'], true))
            && ($rarity === null || $rarity === $item['rarity']);
        $cleared = $guild->expeditions()->where('status', Expedition::COMPLETED)
            ->where('outcome', CombatResult::VICTORY)->where('quest_code', 'like', 'raid-%')
            ->distinct()->pluck('quest_code')->flip();
        $quests = Quest::query()->where(static fn ($query) => $query->whereNull('raid_hall_level')
            ->orWhereIn('raid_hall_level', GuildHall::raidUnlockLevels()))
            ->orderBy('suggested_level')->orderBy('code')->get(['code', 'title', 'suggested_level', 'difficulty', 'raid_hall_level', 'loot_table']);

        $sources = [];
        foreach ($quests as $quest) {
            $items = [];
            foreach ($quest->loot_table['equipment'] ?? [] as $item) {
                if ($match($item)) {
                    $item = EquipmentStats::turnBasedLootItem($item);
                    $alternate = $item['weapon_alternative'] ?? null;
                    unset($item['weapon_alternative']);
                    $items[] = $item;
                    if ($alternate !== null) {
                        $items[] = $alternate;
                    }
                }
            }
            if ($items === []) {
                continue;
            }
            $normalCode = $quest->normalRaidCode();
            $sources[] = [
                'code' => $quest->code, 'title' => $quest->title,
                'kind' => $quest->raid_hall_level === null ? 'quest' : 'raid',
                'mode' => $quest->raid_hall_level === null ? $quest->difficulty : ($normalCode === null ? 'normal' : 'hard'),
                'suggested_level' => $quest->suggested_level,
                'hall_level' => $quest->requiredHallLevel(),
                'needs_normal_clear' => $normalCode !== null && ! $cleared->has($normalCode),
                'items' => $items,
            ];
        }

        $recipes = [];
        foreach ($level <= Progression::MAX_LEVEL ? WorkshopCatalog::recipes($level) : [] as $recipe) {
            $definition = (new ItemDefinition)->forceFill($recipe['item']);
            $item = ['code' => $definition->code, 'slot' => $definition->slot, ...$definition->equipmentDetails()];
            if ($match($item)) {
                $recipes[] = $item;
            }
        }

        return [
            'hall_level' => $guild->hall()->level,
            'workshop_hall_level' => GuildHall::requiredLevelForQuest(min($level, Progression::MAX_LEVEL)),
            'sources' => $sources,
            'recipes' => $recipes,
        ];
    }
}
