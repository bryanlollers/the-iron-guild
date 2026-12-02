<?php

namespace App\Actions\Workshop;

use App\Actions\Guild\UpgradeHall;
use App\Game\DungeonMode;
use App\Game\Inventory\WorkshopCatalog;
use App\Models\Guild;
use App\Models\Quest;

final class FindMaterialSources
{
    public function __construct(private UpgradeHall $upgrades) {}

    /** Encounters whose loot tables drop the material, or the raw material it is processed from. */
    public function handle(Guild $guild, string $code): array
    {
        $guild = $this->upgrades->completeDue($guild);
        $catalog = WorkshopCatalog::materials();
        $materials = [$code => $catalog[$code]['name'] ?? $code];
        foreach (WorkshopCatalog::processing() as $recipe) {
            if ($recipe['output'] === $code) {
                $materials[$recipe['material']] = $recipe['name'];
            }
        }
        $cleared = $guild->victoriousQuestCodes();
        $quests = Quest::query()->dispatchable()
            ->orderBy('suggested_level')->orderBy('title')->get(['code', 'title', 'suggested_level', 'difficulty', 'raid_hall_level', 'loot_table']);
        $sources = [];
        foreach ($quests as $quest) {
            $drops = array_intersect_key($materials, array_fill_keys(array_column($quest->loot_table['materials'] ?? [], 'code'), true));
            if ($drops === []) {
                continue;
            }
            $normal = $quest->normalRaidCode();
            $raid = $quest->raid_hall_level !== null;
            $sources[] = [
                'code' => $quest->code, 'title' => $quest->title, 'level' => $quest->suggested_level,
                'raid' => $raid, 'mode' => $raid ? ($normal === null ? DungeonMode::Normal : DungeonMode::Hard)->value : $quest->difficulty,
                'hall_level' => $quest->requiredHallLevel(), 'needs_normal_clear' => $normal !== null && ! $cleared->has($normal),
                'materials' => array_values($drops),
            ];
        }

        return ['hall_level' => $guild->hall_level, 'sources' => $sources];
    }
}
