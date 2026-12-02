<?php

namespace App\Game;

use App\Game\Combat\CombatRules;
use App\Game\Guild\GuildHall;
use App\Game\Inventory\EquipmentDrops;
use App\Game\Inventory\WorkshopCatalog;
use App\Game\Roster\PartyKind;

final class DungeonCatalog
{
    private const int MAX_DURATION_MINUTES = 360;

    public const array LANE_NAMES = ['Lane 1', 'Lane 2'];

    /** A dungeon raid fields two parties of four. */
    public const int RAID_SIZE = PartyKind::RAID_PARTIES * PartyKind::SLOTS_PER_PARTY;

    public const int RAID_PARTY_SIZE = PartyKind::SLOTS_PER_PARTY;

    private const array LANE_PRESSURE = [[true, false], [false, false]];

    private const int OBJECTIVE_LANE = 1;

    public static function rows(array &$items, array $materials, array $quests): array
    {
        $hardLevels = [];
        $hardQuestsByLevel = [];
        foreach ($quests as $quest) {
            if ($quest['difficulty'] === QuestDifficulty::Hard->value) {
                $level = $quest['suggested_level'];
                $hall = GuildHall::requiredLevelForQuest($level);
                $hardLevels[$hall] = max($hardLevels[$hall] ?? 0, $level);
                if ($quest['victory_gold'] > ($hardQuestsByLevel[$level]['victory_gold'] ?? 0)) {
                    $hardQuestsByLevel[$level] = $quest;
                }
            }
        }

        $rows = [];
        $raidUnlockLevels = GuildHall::raidUnlockLevels();
        $firstRaidHall = min($raidUnlockLevels);
        $lastRaidHall = max($raidUnlockLevels);
        foreach (WorldCatalog::read('dungeon_bosses') as $boss) {
            $hall = $boss['hall'];
            $level = $hardLevels[$hall] ?? throw new \LogicException("Guild Hall level $hall needs a Hard quest to unlock a dungeon.");
            $weights = match (true) {
                $level < 20 => ['rare' => 100],
                $level < 60 => ['rare' => 65, 'epic' => 35],
                default => ['rare' => 45, 'epic' => 45, 'legendary' => 10],
            };
            $equipment = EquipmentDrops::forRaid($level, $weights, $boss, $items)['equipment'];
            $drops = [];
            foreach ($materials as $material) {
                if ($level >= $material['source_level_min'] && $level <= $material['source_level_max']) {
                    $drops[] = [...array_intersect_key($material, array_flip(['code', 'name', 'rarity'])), 'min' => 2, 'max' => 5];
                }
            }
            $catalyst = WorkshopCatalog::catalyst($boss);
            $drops[] = ['code' => $catalyst['code'], 'name' => $catalyst['name'], 'rarity' => $catalyst['rarity'], 'min' => 1, 'max' => 1];

            $title = $boss['dungeon'];
            $duration = match (true) {
                $hall <= 6 => 120 * 60,
                $hall <= 12 => 150 * 60,
                $hall <= 18 => 180 * 60,
                $hall <= 24 => 210 * 60,
                default => 240 * 60,
            };
            $referenceQuest = $hardQuestsByLevel[$level];
            $durationRatio = $duration / $referenceQuest['duration_seconds'];
            $rows[] = [
                'code' => 'raid-'.$boss['code'], 'title' => $title, 'briefing' => $boss['briefing'],
                'raid_hall_level' => $hall, 'suggested_level' => $level, 'difficulty' => QuestDifficulty::Hard->value,
                'duration_seconds' => $duration,
                'victory_gold' => self::victoryGold($referenceQuest, $duration, 0.95),
                'victory_xp_per_member' => max(180 + 22 * $level, (int) round($referenceQuest['victory_xp_per_member'] * $durationRatio * 0.20)),
                'enemy_formation' => json_encode(self::waves($boss, $level), JSON_THROW_ON_ERROR),
                'reward_item_code' => $equipment[0]['code'],
                'loot_table' => json_encode([
                    'version' => 2, 'materials' => $drops, 'rarity_weights' => $weights, 'equipment' => $equipment,
                ], JSON_THROW_ON_ERROR),
                'victory_text' => "{$boss['name']} has fallen. The guild returns from $title with spoils.",
                'defeat_text' => "The raid withdraws from $title to tend its wounded.",
            ];
            if (in_array($hall, $raidUnlockLevels, true)) {
                $normal = $rows[array_key_last($rows)];
                $hardBoss = [...$boss, 'code' => DungeonMode::hardCode($boss['code']), 'gear_prefix' => $boss['gear_prefix'].' Ascendant'];
                $hardWeights = ['epic' => 75, 'legendary' => 25];
                $hardGear = EquipmentDrops::forRaid(60, $hardWeights, $hardBoss, $items)['equipment'];
                $hardDuration = self::MAX_DURATION_MINUTES * 60;
                $hardGoldRate = 1.10 + 0.15 * ($hall - $firstRaidHall) / max(1, $lastRaidHall - $firstRaidHall);
                $rows[] = [
                    ...$normal,
                    'code' => DungeonMode::hardCode($normal['code']),
                    'title' => $title.' (Hard)',
                    'suggested_level' => 60,
                    'duration_seconds' => $hardDuration,
                    'victory_gold' => self::victoryGold($hardQuestsByLevel[60], $hardDuration, $hardGoldRate),
                    'victory_xp_per_member' => 0,
                    'enemy_formation' => json_encode(self::waves($boss, 60, hard: true), JSON_THROW_ON_ERROR),
                    'reward_item_code' => $hardGear[0]['code'],
                    'loot_table' => json_encode([
                        'version' => 2, 'materials' => [[...$drops[array_key_last($drops)], 'min' => 2, 'max' => 3]],
                        'rarity_weights' => $hardWeights, 'equipment' => $hardGear,
                    ], JSON_THROW_ON_ERROR),
                ];
            }
        }

        return $rows;
    }

    /** @param array{victory_gold: int, duration_seconds: int} $quest */
    private static function victoryGold(array $quest, int $duration, float $rate): int
    {
        $reward = $quest['victory_gold'] * $duration / $quest['duration_seconds'] * $rate;

        return 10 * (int) round($reward / 10);
    }

    public static function markedStrikeDamage(int $hallLevel): int
    {
        return match (true) {
            $hallLevel <= 9 => 100,
            $hallLevel <= 21 => 125,
            default => 150,
        };
    }

    public static function laneLayout(string $code, bool $turnBased = false): array
    {
        $layout = self::baseLaneLayout($code);
        if ($turnBased) {
            $layout['objective']['deadline'] = match (true) {
                $code === 'raid-bellkeeper-hard' => 8,
                DungeonMode::isHardCode($code) => 7,
                default => 6,
            };
            $layout['objective']['failure'] = str_replace(['rounds', 'round'], ['turns', 'turn'], $layout['objective']['failure']);
        }

        return $layout;
    }

    private static function baseLaneLayout(string $code): array
    {
        $boss = substr(preg_replace('/-hard$/', '', $code), 5);
        if ($boss === 'bellkeeper') {
            return [
                'lanes' => self::LANE_NAMES,
                'waves' => ['The Flooded Passage', 'The Bell Stairs'],
                'pressure' => self::LANE_PRESSURE,
                'additional_pressures' => ['damage_resistance', 'cleric_stun'],
                'objective' => [
                    'lane' => self::OBJECTIVE_LANE, 'enemy' => 'Drowned Bell-Ringer', 'deadline' => 4, 'penalty' => 'enrage', 'amount' => 2,
                    'success' => 'Lane 2 silences the bells before the toll.',
                    'failure' => 'The bells toll. The Hollow Bellkeeper will enrage two rounds earlier.',
                ],
                'seed_namespace' => 'belfry',
            ];
        }

        static $layouts = null;
        $layouts ??= WorldCatalog::read('dungeon_layouts');

        $layout = $layouts[$boss];
        $layout['objective']['lane'] = self::OBJECTIVE_LANE;

        return [...$layout, 'lanes' => self::LANE_NAMES, 'pressure' => self::LANE_PRESSURE, 'seed_namespace' => $boss];
    }

    /** The turn-based lane waves for a dungeon raid, built from its stored enemy formation. */
    public static function raidWaves(string $code, array $enemyFormation, int $suggestedLevel, bool $hard): array
    {
        $waves = array_map(static fn (array $wave): array => CombatRules::enemyFormation(
            $wave, $suggestedLevel, QuestDifficulty::Normal->value, $code, turnBased: true,
        ), $enemyFormation);

        return self::laneWaves($waves, self::laneLayout($code, true), $hard, turnBased: true, suggestedLevel: $suggestedLevel);
    }

    public static function laneWaves(array $waves, array $layout, bool $hard, bool $turnBased = false, ?int $suggestedLevel = null): array
    {
        $encounters = self::buildLaneWaves($waves, $layout, $hard);
        foreach ($layout['additional_pressures'] ?? [] as $wave => $pressure) {
            $slot = $wave === 0 ? 2 : 0;
            if ($pressure === 'cleric_stun') {
                $encounters[$wave][$slot]['combat']['cleric_stun'] = true;
            } else {
                $encounters[$wave][$slot]['combat']['attack_protection'] = $pressure;
            }
        }
        if ($turnBased) {
            $encounters[2][0]['combat']['enrage_round'] += $hard ? 5 : 1;
        }
        if ($suggestedLevel !== null) {
            $attackBonus = $hard ? 7 : CombatRules::flatQuestAttackBonus($suggestedLevel);
            foreach ($encounters as &$encounter) {
                foreach ($encounter as &$enemy) {
                    $enemy['combat']['attack'] += $attackBonus;
                }
                unset($enemy);
            }
            unset($encounter);
        }

        return $encounters;
    }

    private static function buildLaneWaves(array $waves, array $layout, bool $hard): array
    {
        if ($layout['seed_namespace'] === 'belfry') {
            return self::belfryLanes($waves, $hard);
        }

        [$guards, $wardens, $boss] = $waves;
        $objective = $layout['objective'];
        $waveOne = $waveTwo = [];
        foreach ([0, 1] as $lane) {
            $waveOne[] = self::tune($guards[0], 110, 95);
            $waveOne[] = self::tune($guards[1], 100, 100, $layout['pressure'][0][$lane]);
            if ($lane === $objective['lane']) {
                $keeper = self::tune($guards[0], $hard ? 160 : 130, 70);
                $keeper['name'] = $objective['enemy'];
                $waveTwo[] = $keeper;
                $waveTwo[] = self::tune($keeper, 90, 115, $layout['pressure'][1][$lane]);
            } else {
                $waveTwo[] = self::tune($wardens[0], 115, 95);
                $waveTwo[] = self::tune($wardens[1], 75, 85, $layout['pressure'][1][$lane]);
            }
        }

        $earlyHard = $hard && in_array($layout['seed_namespace'], ['slag-foreman', 'husk-herald', 'ossuary-abbot'], true);
        $bossHealth = $earlyHard ? 87 : ($hard ? 76 : 75);
        $bossAttack = $earlyHard ? 105 : ($hard ? 96 : 92);

        return [$waveOne, $waveTwo, [self::tune($boss[0], $bossHealth, $bossAttack)]];
    }

    private static function tune(array $enemy, int $hp, int $attack, bool $lanePressure = false): array
    {
        $enemy['combat']['max_hp'] = intdiv($enemy['combat']['max_hp'] * $hp, 100);
        $enemy['combat']['attack'] = intdiv($enemy['combat']['attack'] * $attack, 100);
        if ($lanePressure) {
            $enemy['combat']['targeting'] = 'FIXED';
            $enemy['combat']['fixed_rule'] = 'random_lane';
        }

        return $enemy;
    }

    private static function belfryLanes(array $waves, bool $hard): array
    {
        [$watchmen, $wardens, $boss] = $waves;
        $ringers = self::tune($watchmen[0], $hard ? 175 : 120, 60);
        $ringers['name'] = 'Drowned Bell-Ringer';
        $keeper = self::tune($boss[0], $hard ? 82 : 72, $hard ? 98 : 90);

        return [
            [
                self::tune($watchmen[0], 125, 105), self::tune($watchmen[1], 100, 90, self::LANE_PRESSURE[0][0]),
                self::tune($watchmen[3], 90, 90), self::tune($watchmen[4], 90, 95),
            ],
            [
                self::tune($wardens[0], 135, 100), self::tune($wardens[1], 75, 80),
                $ringers, $ringers,
            ],
            [$keeper],
        ];
    }

    private static function waves(array $boss, int $level, bool $hard = false): array
    {
        $health = 35 + 6 * $level;
        $power = 10 + $level;
        $bossEnemy = self::enemy($boss['name'], $level, ($hard ? 15 : 13) * $health, 3 * $power + ($hard ? 15 : 0));
        $bossEnemy += array_intersect_key($boss, array_flip(['targeting', 'tauntable', 'fixed_rule', 'fixed_slot', 'stun_immune', 'delay_immune', 'cleric_stun', 'attack_protection']));
        $bossEnemy['enrage_round'] = $boss['enrage_round'] ?? 8;
        if ($hard) {
            $tier = intdiv($boss['hall'], GuildHall::RAID_UNLOCK_LEVEL) - 1;
            $bossEnemy['max_hp'] = intdiv($bossEnemy['max_hp'] * (100 + 2 * $tier), 100);
            $bossEnemy['enrage_round'] = $tier < 4 ? 7 : 6;
            $bossEnemy['enrage_initial_healing'] = $tier < 4 ? 50 : 25;
        }

        return [
            array_fill(0, 6, self::enemy($boss['guards'][0], $level, $health, $power + ($hard ? 8 : 0))),
            array_fill(0, 4, self::enemy($boss['guards'][1], $level, 2 * $health, $power + ($hard ? 14 : 4))),
            [$bossEnemy],
        ];
    }

    private static function enemy(string $name, int $level, int $hp, int $attack): array
    {
        return ['name' => $name, 'level' => $level, 'max_hp' => (int) round($hp * 1.35), 'power' => (int) round($attack * 1.45), 'armor' => 8 + 2 * $level, 'speed' => 8];
    }
}
