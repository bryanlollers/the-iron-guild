<?php

namespace App\Game;

/**
 * Quest difficulty tiers, in ascending order (FrontierCatalog relies on this order for each level's quest rank).
 * Stored as the string value in catalogs, quests.difficulty and expedition snapshots.
 */
enum QuestDifficulty: string
{
    case Easy = 'easy';
    case Normal = 'normal';
    case Hard = 'hard';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
