<?php

namespace App\Http\Controllers;

use App\Actions\Expeditions\ListDungeonRaids;
use App\Actions\Expeditions\ListQuests;
use App\Actions\Expeditions\ShowSiege;
use App\Http\Requests\ListDungeonRaidsRequest;
use App\Http\Resources\QuestResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class QuestController extends Controller
{
    public function siege(Request $request, ShowSiege $siege): QuestResource
    {
        return new QuestResource($siege->handle($request->user()->guild()->firstOrFail()));
    }

    public function raids(ListDungeonRaidsRequest $request, ListDungeonRaids $raids): AnonymousResourceCollection
    {
        return QuestResource::collection($raids->handle($request->user()->guild()->firstOrFail(), $request->mode()));
    }

    public function index(ListQuests $quests): AnonymousResourceCollection
    {
        return QuestResource::collection($quests->handle());
    }
}
