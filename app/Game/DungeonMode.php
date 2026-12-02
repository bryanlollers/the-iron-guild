<?php

namespace App\Game;

/**
 * The difficulty a dungeon raid is listed and run at. A Hard raid's code is its Normal raid's code
 * followed by HARD_CODE_SUFFIX (built by DungeonCatalog); this enum owns that convention.
 */
enum DungeonMode: string
{
    case Normal = 'normal';
    case Hard = 'hard';

    public const string HARD_CODE_SUFFIX = '-hard';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    public static function hardCode(string $normalCode): string
    {
        return $normalCode.self::HARD_CODE_SUFFIX;
    }

    public static function isHardCode(string $code): bool
    {
        return str_ends_with($code, self::HARD_CODE_SUFFIX);
    }

    public static function ofCode(string $code): self
    {
        return self::isHardCode($code) ? self::Hard : self::Normal;
    }

    /** The Normal raid code a Hard raid code is derived from. */
    public static function normalCode(string $hardCode): string
    {
        return substr($hardCode, 0, -strlen(self::HARD_CODE_SUFFIX));
    }
}
