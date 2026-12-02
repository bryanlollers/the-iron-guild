<?php

namespace App\Game;

use App\Game\Guild\GuildHall;
use App\Game\Roster\PartyKind;
use App\Game\Roster\Progression;

final class SiegeCatalog
{
    public const CODE = 'raid-iron-crown-siege';

    public const SIZE = PartyKind::SIEGE_PARTIES * PartyKind::SLOTS_PER_PARTY;

    public const ENRAGE_TURN = 9;

    /** Percentage of healing the raid still receives on the Iron Sovereign's enrage turn. */
    public const ENRAGE_INITIAL_HEALING = 25;

    public const WIPE_TURN = 12;

    public const WAVE_RECOVERY_PERCENT = 30;

    public const WAVE_NAMES = [
        'The Gate Watch', 'The Siege Engines', 'The Iron Gatekeeper', 'The Three Bastions',
        'The Crown Forgebinder', 'The Hollow Guard', 'The Crown’s Twin Regents', 'The Iron Sovereign',
    ];

    public static function row(): array
    {
        $gate = [
            ...array_fill(0, 2, self::enemy('Gate Guard', 1400, 245, 155, 85, 40)),
            ...array_fill(0, 4, self::enemy('Watch Attacker', 850, 280, 105, 57, 48)),
        ];
        $waves = [
            [...$gate, ...$gate, ...$gate],
            array_fill(0, 6, self::enemy('Siege Engine', 2200, 160, 128, 64, 39)),
            [self::enemy(self::WAVE_NAMES[2], 10000, 245, 155, 85, 40, ['attack_protection' => 'magic_immunity', 'boss' => true])],
            array_map(static fn (string $name): array => self::enemy($name, 3500, 245, 155, 85, 40, ['boss' => true]),
                ['First Bastion', 'Second Bastion', 'Third Bastion']),
            [...array_fill(0, 3, self::enemy('Forge Attendant', 3000, 440, 155, 85, 48, ['boss' => true])),
                self::enemy(self::WAVE_NAMES[4], 10000, 900, 180, 110, 65, ['boss' => true])],
            array_fill(0, 6, self::enemy('Hollow Guard', 2200, 330, 150, 85, 44, ['boss' => true])),
            [self::enemy('Left Regent', 8500, 470, 165, 100, 52, ['boss' => true]),
                self::enemy('Right Regent', 8500, 470, 165, 100, 52, ['boss' => true])],
            [...array_fill(0, 3, self::enemy('Sovereign Guard', 1150, 360, 145, 83, 45, ['boss' => true])),
                self::enemy(self::WAVE_NAMES[7], 16800, 650, 190, 115, 65, ['boss' => true])],
        ];

        return [
            'code' => self::CODE,
            'title' => 'The Siege of the Iron Crown',
            'briefing' => 'Muster six parties to conquer the Iron Crown, the former stronghold of the old kingdom. Overcome its defenders and defeat the Iron Sovereign.',
            'raid_hall_level' => GuildHall::MAX_LEVEL,
            'suggested_level' => Progression::MAX_LEVEL,
            'difficulty' => QuestDifficulty::Hard->value,
            'duration_seconds' => 12 * 3600,
            'victory_gold' => 0,
            'victory_xp_per_member' => 0,
            'enemy_formation' => json_encode($waves, JSON_THROW_ON_ERROR),
            'reward_item_code' => null,
            'loot_table' => json_encode(['version' => 2, 'equipment' => [], 'materials' => [], 'rarity_weights' => (object) []], JSON_THROW_ON_ERROR),
            'victory_text' => 'The Iron Sovereign has fallen. The Iron Crown has been conquered. Your guild has earned the right to bear the title of The Iron Guild.',
            'defeat_text' => 'The guild withdraws from the Iron Crown and regroups at the Guild Hall.',
        ];
    }

    private static function enemy(string $name, int $hp, int $attack, int $defense, int $magicDefense, int $speed, array $rules = []): array
    {
        return ['name' => $name, 'combat' => [
            'level' => Progression::MAX_LEVEL, 'max_hp' => $hp, 'attack' => $attack, 'defense' => $defense,
            'magic_defense' => $magicDefense, 'speed' => $speed, 'evasion' => 8, 'dex' => 36, 'crit' => 0,
            'damage_type' => 'physical', 'targeting' => 'RANDOM', 'tauntable' => true, ...$rules,
        ]];
    }
}
