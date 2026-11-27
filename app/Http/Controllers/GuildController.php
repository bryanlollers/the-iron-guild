<?php

namespace App\Http\Controllers;

use App\Actions\Guild\UpgradeHall;
use App\Http\Requests\RosterPageRequest;
use App\Http\Resources\GuildResource;
use App\Http\Resources\RosterPage;
use App\Models\GuildActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class GuildController extends Controller
{
    public function show(Request $request, UpgradeHall $upgrade): JsonResponse
    {
        $guild = $upgrade->completeDue($request->user()->guild()->firstOrFail());

        return (new GuildResource($guild->loadCount('adventurers')))->response()->setStatusCode(200);
    }

    public function activity(RosterPageRequest $request, UpgradeHall $upgrade): JsonResponse
    {
        $guild = $upgrade->completeDue($request->user()->guild()->firstOrFail());
        $page = $guild->activities()->orderByDesc('id')->cursorPaginate($request->pageSize(), cursor: $request->pageCursor());

        return RosterPage::response($page, $page->getCollection()->map(static fn (GuildActivity $activity): array => [
            'id' => (string) $activity->id,
            'kind' => $activity->kind,
            'description' => $activity->description,
            'occurred_at' => $activity->created_at->toISOString(),
        ]));
    }
}
