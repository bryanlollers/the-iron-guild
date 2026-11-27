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

    public function questBandStart(): int
    {
        return $this->level === 1 ? 1 : self::questCap($this->level - 1) + 1;
    }

    public function prerequisiteRaidHallLevel(): ?int
    {
        $target = $this->level + 1;

        return $target >= 6 && in_array($target, self::raidUnlockLevels(), true) ? $target - 3 : null;
    }

    public function nextUpgrade(array $requirements): ?array
    {
        $target = $this->level + 1;
        if ($target > self::MAX_LEVEL) {
            return null;
        }

        $next = new self($target);
        $baseCost = match ($target) {
            2 => 80,
            3 => 160,
            default => 100 * $target + 10 * $target ** 2 + 25 * ($target - 4) ** 2,
        };
        $costProgress = ($target - 2) / (self::MAX_LEVEL - 2);
        $costIncrease = 5 * (int) round(71100 * $costProgress ** 3 / 5);

        return [
            'target_level' => $target,
            'cost_gold' => match ($target) {
                5 => 1600,
                6 => 1700,
                7 => 2750,
                8 => 3000,
                default => $baseCost + $costIncrease,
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
