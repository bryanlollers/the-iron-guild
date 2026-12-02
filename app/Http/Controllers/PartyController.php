<?php

namespace App\Http\Controllers;

use App\Actions\Parties\ManageParty;
use App\Game\Roster\PartyKind;
use App\Http\Requests\RosterPageRequest;
use App\Http\Requests\SavePartyRequest;
use App\Http\Resources\PartyResource;
use App\Http\Resources\RosterPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class PartyController extends Controller
{
    public function index(RosterPageRequest $request): JsonResponse
    {
        $kind = $request->validate(['kind' => ['sometimes', Rule::enum(PartyKind::class)]])['kind'] ?? PartyKind::Quest->value;
        $page = $request->user()->guild->parties()->where('kind', $kind)->with(['members.equipment.definition', 'members.guild'])->withExists('pendingExpeditions as locked')->orderBy('id')
            ->cursorPaginate($request->pageSize(), cursor: $request->pageCursor());

        return RosterPage::response($page, PartyResource::collection($page->items()));
    }

    public function show(Request $request, string $id): PartyResource
    {
        return new PartyResource($request->user()->guild->parties()->with(['members.equipment.definition', 'members.guild'])->withExists('pendingExpeditions as locked')->findOrFail($id));
    }

    public function store(SavePartyRequest $request, ManageParty $parties): JsonResponse
    {
        $party = $parties->save(
            $request->user()->guild,
            null,
            $request->validated('name'),
            $request->validated('member_ids', []),
            $request->validated('kind'),
            $request->validated('formation_type'),
            secondFormation: $request->validated('second_formation_type'),
            firstPartySize: $request->validated('first_party_size') === null ? null : (int) $request->validated('first_party_size'),
            siegeParties: $request->validated('siege_parties'),
        );

        return (new PartyResource($party))->response()->setStatusCode(201);
    }

    public function update(SavePartyRequest $request, ManageParty $parties, string $id): PartyResource
    {
        return new PartyResource($parties->save(
            $request->user()->guild,
            $id,
            $request->validated('name'),
            $request->validated('member_ids', []),
            formationType: $request->validated('formation_type'),
            secondFormation: $request->validated('second_formation_type'),
            firstPartySize: $request->validated('first_party_size') === null ? null : (int) $request->validated('first_party_size'),
            siegeParties: $request->validated('siege_parties'),
        ));
    }

    public function destroy(Request $request, ManageParty $parties, string $id): Response
    {
        $parties->delete($request->user()->guild, $id);

        return response()->noContent();
    }
}
