<?php

namespace App\Http\Controllers;

use App\Actions\Expeditions\ListDungeonRaids;
use App\Game\Roster\PartyKind;
use App\Game\SiegeCatalog;
use App\Http\Resources\QuestResource;
use App\Models\Quest;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class QuestController extends Controller
{
    public function siege(Request $request): QuestResource
    {
        $siege = Quest::query()->findOrFail(SiegeCatalog::CODE);
        $siege->setAttribute('party_issues', $siege->partyIssues($request->user()->guild()->firstOrFail()->lineups(PartyKind::Siege)));

        return new QuestResource($siege);
    }

    public function raids(Request $request, ListDungeonRaids $raids): AnonymousResourceCollection
    {
        return QuestResource::collection($raids->handle($request->user()->guild()->firstOrFail(), $request->query('mode') === 'hard'));
    }

    public function index(): AnonymousResourceCollection
    {
        return QuestResource::collection(
            Quest::query()->whereNull('raid_hall_level')->with('rewardItem')->orderBy('suggested_level')->orderBy('duration_seconds')->orderBy('code')->get()
        );
    }
}
