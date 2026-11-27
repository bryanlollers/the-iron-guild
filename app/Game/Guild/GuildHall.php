<?php

namespace App\Game\Guild;

final class GuildHall
{
    public const MAX_LEVEL = 30;

    public const RAID_UNLOCK_LEVEL = 3;

    public static function raidUnlockLevels(): array
    {
        return range(self::RAID_UNLOCK_LEVEL, self::MAX_LEVEL, 3);
    }

    private const QUEST_LEVEL_CAPS = [1 => 3, 2 => 6, 3 => 10];

    private const UPGRADES = [
        2 => ['cost_gold' => 80, 'requirements' => ['recruits' => 3, 'victories' => 3]],
        3 => ['cost_gold' => 160, 'requirements' => ['recruits' => 6, 'victories' => 8, 'distinct_quests' => 3]],
    ];

    public function __construct(public readonly int $level) {}

    public function capacity(): int
    {
        return 6 + 4 * min(2, $this->level - 1) + 2 * max(0, $this->level - 3);
    }

    public function recruitmentBaseFee(): int
    {
        return 25 + 15 * ($this->level - 1);
    }

    public static function requiredLevelForQuest(int $questLevel): int
    {
        for ($hallLevel = 1; $hallLevel <= self::MAX_LEVEL; $hallLevel++) {
            if ($questLevel <= self::questCap($hallLevel)) {
                return $hallLevel;
            }
        }

        throw new \LogicException('Quest level is outside the quest catalog.');
    }

    public static function questCap(int $hallLevel): int
    {
        return self::QUEST_LEVEL_CAPS[$hallLevel] ?? 10 + intdiv(50 * ($hallLevel - 3), self::MAX_LEVEL - 3);
    }

    public function recruitLevel(): int
    {
        return $this->level <= 3 ? $this->level : self::questCap($this->level - 1) - 2;
    }

    public function nextUpgrade(array $progress, ?array $hardQuest): ?array
    {
        $target = $this->level + 1;
        if ($target > self::MAX_LEVEL) {
            return null;
        }

        $next = new self($target);
        $upgrade = self::UPGRADES[$target] ?? [
            'cost_gold' => 100 * $target + 10 * $target ** 2 + 25 * ($target - 4) ** 2,
            'requirements' => [
                'recruits' => min(16, $target + 4),
                'victories' => 8 + 4 * ($target - 3),
                'distinct_quests' => $target,
            ],
        ];
        $requirements = [];
        foreach ($upgrade['requirements'] as $code => $required) {
            $current = $progress[$code];

            $requirements[] = [
                'code' => $code,
                'current' => $current,
                'required' => $required,
                'met' => $current >= $required,
            ];
        }
        $requirements[] = [
            'code' => 'hard_quest_win',
            'current' => $progress['hard_quest_win'],
            'required' => 1,
            'met' => $progress['hard_quest_win'] === 1,
            'quest' => $hardQuest,
        ];

        $costProgress = ($target - 2) / (self::MAX_LEVEL - 2);
        $costIncrease = 5 * (int) round(71100 * $costProgress ** 3 / 5);

        return [
            'target_level' => $target,
            'cost_gold' => match ($target) {
                5 => 1600,
                6 => 1700,
                7 => 2750,
                8 => 3000,
                default => $upgrade['cost_gold'] + $costIncrease,
            },
            'duration_seconds' => self::constructionDuration($target),
            'roster_capacity' => $next->capacity(),
            'recruitment' => ['level' => $next->recruitLevel(), 'base_cost_gold' => $next->recruitmentBaseFee()],
            'quest_unlocks' => ['from' => self::questCap($this->level) + 1, 'to' => self::questCap($target)],
            'requirements' => $requirements,
        ];
    }

    private static function constructionDuration(int $target): int
    {
        $progress = ($target - 1) / (self::MAX_LEVEL - 1);
        $intervals = (int) round(7 * 24 * 12 * $progress ** 2);

        return $intervals * 300;
    }
}
