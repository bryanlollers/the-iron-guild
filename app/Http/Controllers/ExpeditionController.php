<?php

namespace App\Http\Controllers;

use App\Actions\Expeditions\DispatchExpedition;
use App\Actions\Expeditions\ListExpeditions;
use App\Actions\Expeditions\ReadExpeditionRecord;
use App\Http\Requests\DispatchExpeditionRequest;
use App\Http\Requests\ExpeditionPageRequest;
use App\Http\Resources\ExpeditionJournalResource;
use App\Http\Resources\ExpeditionResource;
use App\Http\Resources\RosterPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpeditionController extends Controller
{
    public function index(ExpeditionPageRequest $request, ListExpeditions $expeditions): JsonResponse
    {
        $page = $expeditions->handle(
            $request->user()->guild,
            $request->validated('status'),
            $request->pageSize(),
            $request->pageCursor(),
        );

        return RosterPage::response($page, ExpeditionResource::collection($page->items()));
    }

    public function store(DispatchExpeditionRequest $request, DispatchExpedition $dispatch): JsonResponse
    {
        $expedition = $dispatch->handle(
            $request->user()->guild,
            $request->validated('party_id'),
            $request->validated('quest_code'),
            $request->validated('dispatch_key'),
            $request->boolean('swap_lanes'),
        );

        return (new ExpeditionResource($expedition))->response()->setStatusCode($expedition->wasRecentlyCreated ? 201 : 200);
    }

    public function show(Request $request, string $id): ExpeditionResource
    {
        return new ExpeditionResource($request->user()->guild->expeditions()->currentRuleset()->findOrFail($id));
    }

    public function journal(Request $request, ReadExpeditionRecord $records, string $id): ExpeditionJournalResource
    {
        ['expedition' => $expedition, 'definitions' => $definitions] = $records->journal($request->user()->guild, $id);

        return new ExpeditionJournalResource($expedition, $definitions);
    }

    public function replay(Request $request, ReadExpeditionRecord $records, string $id): JsonResponse
    {
        return response()->json($records->replay($request->user()->guild()->firstOrFail(), $id), headers: [
            'Content-Disposition' => "attachment; filename=\"iron-guild-replay-$id.json\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
