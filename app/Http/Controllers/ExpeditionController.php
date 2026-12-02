<?php

namespace App\Http\Controllers;

use App\Actions\Expeditions\DispatchExpedition;
use App\Game\Guild\GuildConflict;
use App\Http\Requests\DispatchExpeditionRequest;
use App\Http\Requests\ExpeditionPageRequest;
use App\Http\Resources\ExpeditionJournalResource;
use App\Http\Resources\ExpeditionResource;
use App\Http\Resources\RosterPage;
use App\Models\Expedition;
use App\Models\ItemDefinition;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ExpeditionController extends Controller
{
    public function index(ExpeditionPageRequest $request): JsonResponse
    {
        $query = $request->user()->guild->expeditions();
        if (($status = $request->validated('status')) !== null) {
            $query->where('status', $status);
        }
        if ($status === Expedition::COMPLETED) {
            $query->select('expeditions.*')->selectRaw('COALESCE(completed_at, started_at) as completion_order');
        }
        $page = $query->orderByDesc($request->orderColumn())->orderByDesc('id')
            ->cursorPaginate($request->pageSize(), cursor: $request->pageCursor());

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
        return new ExpeditionResource($request->user()->guild->expeditions()->findOrFail($id));
    }

    public function journal(Request $request, string $id): ExpeditionJournalResource
    {
        $expedition = $request->user()->guild->expeditions()->with('journal')->findOrFail($id);
        if ($expedition->status === Expedition::PENDING) {
            throw new GuildConflict('journal_pending', 'The journal will be available after settlement.');
        }

        return new ExpeditionJournalResource($expedition, ItemDefinition::whereKey($expedition->rewardItemCodes())->get()->keyBy('code'));
    }

    public function replay(Request $request, string $id): JsonResponse
    {
        $expedition = $request->user()->guild()->firstOrFail()->expeditions()->with('journal')->findOrFail($id);
        $replay = $expedition->journal?->replay;
        abort_if($expedition->status !== Expedition::COMPLETED || $replay === null, 404);

        return response()->json($replay, headers: [
            'Content-Disposition' => "attachment; filename=\"iron-guild-replay-$id.json\"",
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
