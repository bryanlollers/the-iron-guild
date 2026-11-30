<?php

namespace App\Game;

use RuntimeException;

final class WorldCatalog
{
    private const FRONTIER_CATALOGS = [
        'quests',
        'enemies',
        'items',
        'materials',
    ];

    private static ?array $frontier = null;

    public static function read(string $catalog): array
    {
        if (! in_array($catalog, self::FRONTIER_CATALOGS, true)) {
            return self::readSource($catalog);
        }

        self::$frontier ??= FrontierCatalog::build(
            self::readSource('frontier_quest_text')
        );

        return self::$frontier[$catalog];
    }

    private static function readSource(string $catalog): array
    {
        $contents = file_get_contents(
            database_path('data/'.$catalog.'.json')
        );

        if ($contents === false) {
            throw new RuntimeException(
                'The world catalog could not be read.'
            );
        }

        return json_decode(
            $contents,
            true,
            512,
            JSON_THROW_ON_ERROR
        );
    }
}
