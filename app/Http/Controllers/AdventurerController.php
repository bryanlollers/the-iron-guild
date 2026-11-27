<?php

namespace App\Http\Controllers;

use App\Actions\Guild\UpgradeHall;
use App\Actions\Roster\DismissAdventurer;
use App\Actions\Roster\RecruitAdventurer;
use App\Actions\Roster\RecruitmentBoard;
use App\Http\Requests\DismissAdventurerRequest;
use App\Http\Requests\RecruitAdventurerRequest;
use App\Http\Requests\RosterPageRequest;
use App\Http\Resources\AdventurerResource;
use App\Http\Resources\RecruitmentOfferResource;
use App\Http\Resources\RosterPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;

class AdventurerController extends Controller
{
    public function offers(Request $request, RecruitmentBoard $board): AnonymousResourceCollection
    {
        $result = $board->offers($request->user()->guild);

        return RecruitmentOfferResource::collection($result['offers'])->additional([
            'meta' => [
                'refresh_at' => $result['refresh_at'],
                'can_refresh' => app()->environment('local'),
            ],
        ]);
    }

    public function refreshOffers(Request $request, RecruitmentBoard $board): Response
    {
        abort_unless(app()->environment('local'), 404);

        $board->offers($request->user()->guild, refresh: true);

        return response()->noContent();
    }

    public function lockOffer(Request $request, RecruitmentBoard $board, string $id): Response
    {
        $board->setLock($request->user()->guild, $id, true);

        return response()->noContent();
    }

    public function unlockOffer(Request $request, RecruitmentBoard $board, string $id): Response
    {
        $board->setLock($request->user()->guild, $id, false);

        return response()->noContent();
    }

    public function index(RosterPageRequest $request, UpgradeHall $upgrades): JsonResponse
    {
        $guild = $upgrades->completeDue($request->user()->guild()->firstOrFail());
        $page = $guild->adventurers()->with('equipment.definition')->withExists(['parties as busy' => fn ($query) => $query->has('pendingExpeditions')])->orderBy('id')
            ->cursorPaginate($request->pageSize(), cursor: $request->pageCursor());

        return RosterPage::response($page, AdventurerResource::collection($page->items()));
    }

    public function show(Request $request, string $id, UpgradeHall $upgrades): AdventurerResource
    {
        $guild = $upgrades->completeDue($request->user()->guild()->firstOrFail());

        return new AdventurerResource($guild->adventurers()->with('equipment.definition')->withExists(['parties as busy' => fn ($query) => $query->has('pendingExpeditions')])->findOrFail($id));
    }

    public function store(RecruitAdventurerRequest $request, RecruitAdventurer $recruit): JsonResponse
    {
        $adventurer = $recruit->handle($request->user()->guild, $request->validated('offer_id'), $request->validated('name'));

        return (new AdventurerResource($adventurer))->response()->setStatusCode(201);
    }

    public function destroy(DismissAdventurerRequest $request, DismissAdventurer $dismiss, string $id): Response
    {
        $dismiss->handle($request->user()->guild, $id);

        return response()->noContent();
    }
}
