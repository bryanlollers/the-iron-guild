<?php

namespace App\Http\Controllers;

use App\Actions\Guild\ListGuildActivity;
use App\Actions\Guild\UpgradeHall;
use App\Http\Requests\RosterPageRequest;
use App\Http\Resources\GuildActivityResource;
use App\Http\Resources\GuildResource;
use App\Http\Resources\RosterPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GuildController extends Controller
{
    public function show(Request $request, UpgradeHall $upgrade): JsonResponse
    {
        $guild = $upgrade->completeDue($request->user()->guild()->firstOrFail());

        return (new GuildResource($guild->loadSummary()))->response()->setStatusCode(200);
    }

    public function activity(RosterPageRequest $request, ListGuildActivity $activity): JsonResponse
    {
        $page = $activity->handle($request->user()->guild()->firstOrFail(), $request->pageSize(), $request->pageCursor());

        return RosterPage::response($page, GuildActivityResource::collection($page->items()));
    }
}
