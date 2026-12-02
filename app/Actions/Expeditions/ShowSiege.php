<?php

namespace App\Actions\Expeditions;

use App\Game\Roster\PartyKind;
use App\Game\SiegeCatalog;
use App\Models\Guild;
use App\Models\Quest;

final class ShowSiege
{
    public function handle(Guild $guild): Quest
    {
        $siege = Quest::query()->findOrFail(SiegeCatalog::CODE);
        $siege->setAttribute('party_issues', $siege->partyIssues($guild->lineups(PartyKind::Siege)));

        return $siege;
    }
}
