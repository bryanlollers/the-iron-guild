<?php

namespace Database\Seeders;

use App\Game\DungeonCatalog;
use App\Game\Inventory\EquipmentDrops;
use App\Game\Inventory\EquipmentStats;
use App\Game\Inventory\SiegeEquipment;
use App\Game\Inventory\WorkshopCatalog;
use App\Game\QuestDifficulty;
use App\Game\SiegeCatalog;
use App\Game\WorldCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

class QuestCatalogSeeder extends Seeder
{
    public function run(): void
    {
        $items = array_column(WorldCatalog::read('items'), null, 'code');
        foreach ($items as &$item) {
            $item['raid_code'] = null;
            $item['item_level'] = $item['minimum_level'];
            $item['rarity'] = EquipmentStats::rarity($item['rarity'], $item['item_level'], $item['minimum_level']);
        }
        unset($item);
        $materials = array_column(WorldCatalog::read('materials'), null, 'code');
        $workshopMaterials = WorkshopCatalog::materials();
        $enemies = array_column(WorldCatalog::read('enemies'), null, 'code');
        $quests = [];

        foreach (WorldCatalog::read('quests') as $entry) {
            $materialDrops = $entry['material_drops'];
            foreach (array_diff(WorkshopCatalog::questMaterials($entry['suggested_level'], $entry['difficulty']), array_column($materialDrops, 'code')) as $code) {
                $materialDrops[] = ['code' => $code, 'min' => 1, 'max' => $entry['difficulty'] === QuestDifficulty::Hard->value ? 3 : 2];
            }
            $loot = [
                'version' => 2,
                'materials' => array_map(static fn (array $drop): array => [
                    ...$drop, 'name' => $workshopMaterials[$drop['code']]['name'], 'rarity' => $workshopMaterials[$drop['code']]['rarity'],
                ], $materialDrops),
                ...EquipmentDrops::forQuest($entry, $items),
            ];
            $formation = array_map(static fn (string $code): array => $enemies[$code], $entry['enemies']);
            unset($entry['material_drops'], $entry['equipment_drops'], $entry['enemies']);

            $quests[] = [
                ...$entry,
                'enemy_formation' => json_encode($formation, JSON_THROW_ON_ERROR),
                'reward_item_code' => $loot['equipment'][0]['code'],
                'loot_table' => json_encode($loot, JSON_THROW_ON_ERROR),
                'victory_text' => 'The party returns from '.$entry['title'].' and reports the contract fulfilled.',
                'defeat_text' => 'The party retreats from '.$entry['title'].' to regroup at the Guild Hall.',
            ];
        }

        $longestQuest = max(array_column($quests, 'duration_seconds'));

        foreach ($quests as &$quest) {
            $previousDuration = max(
                60,
                (int) round($quest['duration_seconds'] * 10800 / $longestQuest)
            );

            $newDuration = $this->questDuration(
                $quest['suggested_level'],
                $quest['difficulty']
            );

            $durationRatio = $newDuration / $previousDuration;

            $quest['victory_gold'] = (int) round(
                $quest['victory_gold'] * $durationRatio
            );

            $quest['victory_xp_per_member'] = (int) round(
                $quest['victory_xp_per_member'] * $durationRatio
            );

            $quest['duration_seconds'] = $newDuration;
        }

        unset($quest);

        $raids = DungeonCatalog::rows($items, $materials, $quests);
        DB::transaction(function () use ($items, $workshopMaterials, $quests, $raids): void {
            $this->storeItemDefinitions(array_values($items));
            $this->storeItemDefinitions([...SiegeEquipment::definitions(), ...SiegeEquipment::exchangeDefinitions()]);
            DB::table('material_definitions')->upsert(array_values($workshopMaterials), ['code']);
            DB::table('quests')->upsert($quests, ['code']);
            DB::table('quests')->upsert($raids, ['code']);
            DB::table('quests')->upsert([SiegeCatalog::row()], ['code']);
        });
    }

    private function storeItemDefinitions(array $items): void
    {
        $mechanics = array_flip(['slot', 'equipment_type', 'item_level', 'minimum_level', 'rarity', 'raid_code']);
        foreach (array_chunk($items, 200) as $chunk) {
            $existing = DB::table('item_definitions')->whereIn('code', array_column($chunk, 'code'))
                ->get(array_merge(['code'], array_keys($mechanics)))->keyBy('code');
            foreach ($chunk as $item) {
                $saved = $existing->get($item['code']);
                if ($saved !== null && array_intersect_key((array) $saved, $mechanics) != array_intersect_key($item, $mechanics)) {
                    throw new LogicException("Item definition {$item['code']} already exists with different mechanics. Use a new item code.");
                }
            }
            DB::table('item_definitions')->upsert($chunk, ['code'], ['name']);
        }
    }

    private function questDuration(int $level, string $difficulty): int
    {
        $minutes = match (true) {
            $level <= 3 => [1, 2, 5],
            $level <= 6 => [3, 5, 10],
            $level <= 10 => [5, 10, 15],
            $level <= 20 => [15, 30, 45],
            $level <= 30 => [30, 45, 60],
            $level <= 40 => [45, 60, 90],
            $level <= 50 => [60, 90, 120],
            default => [75, 120, 180],
        };

        $index = match ($difficulty) {
            QuestDifficulty::Easy->value => 0,
            QuestDifficulty::Normal->value => 1,
            QuestDifficulty::Hard->value => 2,
        };

        return $minutes[$index] * 60;
    }
}
