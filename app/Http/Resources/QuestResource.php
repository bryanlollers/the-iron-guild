<?php

namespace App\Http\Resources;

use App\Game\DungeonCatalog;
use App\Game\Guild\ResearchCatalog;
use App\Game\Inventory\EquipmentStats;
use App\Game\Inventory\SiegeEquipment;
use App\Game\SiegeCatalog;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class QuestResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $guild = $request->user()->guild;
        $raid = $this->raid_hall_level !== null;
        $gold = $this->resource->victoryGold($guild);

        $siege = $this->code === SiegeCatalog::CODE;

        $loot = $this->loot_table;

        if ($siege) {
            $loot['equipment'] = SiegeEquipment::possibleLoot();

            $loot['materials'] = [
                [
                    'code' => SiegeEquipment::SIGIL_CODE,
                    'name' => SiegeEquipment::SIGIL_NAME,
                    'rarity' => 'legendary',
                    'min' => 0,
                    'max' => SiegeEquipment::maxSigils(),
                ],
            ];
        }

        if (isset($loot['equipment'])) {
            $loot['equipment'] = array_map(
                EquipmentStats::turnBasedLootItem(...),
                $loot['equipment']
            );
        }
        $layout = $raid && ! $siege ? DungeonCatalog::laneLayout($this->code, true) : null;
        $waves = $layout === null ? $this->enemy_formation : DungeonCatalog::raidWaves(
            $this->code, $this->enemy_formation, $this->suggested_level, $this->resource->normalRaidCode() !== null,
        );

        return [
            'code' => $this->code,
            'title' => $this->title,
            'briefing' => $this->briefing,
            'duration_seconds' => ResearchCatalog::adjust($this->duration_seconds, -($guild?->researchEffect($raid ? 'raid_time' : 'quest_time') ?? 0)),
            'required_hall_level' => $this->resource->requiredHallLevel(),
            'difficulty' => $this->difficulty,
            'combat_model' => 'turn-based',
            ...($siege ? [
                'waves' => array_map(static fn (array $wave): array => array_column($wave, 'name'), $waves),
                'raid_size' => SiegeCatalog::SIZE,
                'enrage_round' => SiegeCatalog::ENRAGE_TURN,
                'enrage_initial_healing' => SiegeCatalog::ENRAGE_INITIAL_HEALING,
                'siege_wipe_turn' => SiegeCatalog::WIPE_TURN,
                'siege_wave_names' => SiegeCatalog::WAVE_NAMES,
                'siege_recovery_percent' => SiegeCatalog::WAVE_RECOVERY_PERCENT,
            ] : ($raid ? [
                'waves' => array_map(static fn (array $wave): array => array_column($wave, 'name'), $waves),
                'raid_size' => DungeonCatalog::RAID_SIZE,
                'lane_plan' => array_intersect_key($layout, array_flip(['lanes', 'waves', 'pressure', 'additional_pressures', 'objective'])),
                'enrage_round' => $waves[2][0]['combat']['enrage_round'] ?? null,
                'enrage_initial_healing' => $waves[2][0]['combat']['enrage_initial_healing'] ?? null,
                'marked_strike_damage' => DungeonCatalog::markedStrikeDamage($this->raid_hall_level),
                'normal_cleared' => $this->resource->normalRaidCode() === null || (bool) $this->normal_cleared,
            ] : [])),
            ...($this->party_issues !== null ? ['party_issues' => (object) $this->party_issues] : []),
            'loot' => $loot,
            'suggested_level' => $this->suggested_level,
            'victory_gold' => $gold['gold'],
            'net_victory_gold' => $gold['gold'] - $gold['adventurer_pay'],
            'victory_xp_per_member' => ResearchCatalog::adjust($this->victory_xp_per_member, $guild?->researchEffect('xp') ?? 0),
            'reward_item_code' => $this->reward_item_code,
            'reward_item_name' => $this->rewardItem?->name,
        ];
    }
}
