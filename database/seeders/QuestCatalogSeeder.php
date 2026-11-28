<?php

namespace Database\Seeders;

use App\Game\DungeonCatalog;
use App\Game\Inventory\EquipmentDrops;
use App\Game\Inventory\EquipmentStats;
use App\Game\Inventory\SiegeEquipment;
use App\Game\Inventory\WorkshopCatalog;
use App\Game\SiegeCatalog;
use App\Game\WorldCatalog;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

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
                $materialDrops[] = ['code' => $code, 'min' => 1, 'max' => $entry['difficulty'] === 'hard' ? 3 : 2];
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
            $quest['duration_seconds'] = max(60, (int) round($quest['duration_seconds'] * 10800 / $longestQuest));
        }
        unset($quest);

        $raids = DungeonCatalog::rows($items, $materials, $quests);
        DB::transaction(function () use ($items, $workshopMaterials, $quests, $raids): void {
            foreach (array_chunk($items, 200) as $chunk) {
                DB::table('item_definitions')->upsert(array_values($chunk), ['code']);
            }
            DB::table('item_definitions')->upsert([...SiegeEquipment::definitions(), ...SiegeEquipment::exchangeDefinitions()], ['code']);
            DB::table('material_definitions')->upsert(array_values($workshopMaterials), ['code']);
            DB::table('quests')->upsert($quests, ['code']);
            DB::table('quests')->upsert($raids, ['code']);
            DB::table('quests')->upsert([SiegeCatalog::row()], ['code']);
        });
    }
}
