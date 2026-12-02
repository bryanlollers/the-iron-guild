<?php

namespace App\Actions\Expeditions;

use App\Actions\Guild\UpgradeHall;
use App\Game\DungeonMode;
use App\Game\Guild\GuildHall;
use App\Game\Roster\PartyKind;
use App\Game\SiegeCatalog;
use App\Models\Guild;
use App\Models\Quest;
use Illuminate\Database\Eloquent\Collection;

final class ListDungeonRaids
{
    public function __construct(private UpgradeHall $upgrades) {}

    /** @return Collection<int, Quest> the unlocked dungeons; Hard mode lists only after the hall reaches its maximum level */
    public function handle(Guild $guild, DungeonMode $mode): Collection
    {
        $hard = $mode === DungeonMode::Hard;
        $guild = $this->upgrades->completeDue($guild);
        $hallLevel = $guild->hall()->level;
        if ($hard && $hallLevel < GuildHall::MAX_LEVEL) {
            return new Collection;
        }

        $raids = Quest::query()->with('rewardItem')
            ->where('code', '<>', SiegeCatalog::CODE)
            ->where('code', $hard ? 'like' : 'not like', '%'.DungeonMode::HARD_CODE_SUFFIX)
            ->whereIn('raid_hall_level', GuildHall::raidUnlockLevels())
            ->where('raid_hall_level', '<=', $hallLevel)
            ->orderByDesc('suggested_level')->orderByDesc('raid_hall_level')->get();

        if ($hard) {
            $cleared = $guild->victoriousQuestCodes($raids->map->normalRaidCode()->all());
            foreach ($raids as $raid) {
                $raid->setAttribute('normal_cleared', $cleared->has($raid->normalRaidCode()));
            }
        }

        $groups = $guild->lineups(PartyKind::Raid);
        foreach ($raids as $raid) {
            $raid->setAttribute('party_issues', $raid->partyIssues($groups));
        }

        return $raids;
    }
}
