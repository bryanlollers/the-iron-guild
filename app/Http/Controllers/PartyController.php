<?php

namespace App\Http\Controllers;

use App\Actions\Parties\ManageParty;
use App\Actions\Parties\ReadParties;
use App\Http\Requests\PartyPageRequest;
use App\Http\Requests\SavePartyRequest;
use App\Http\Resources\PartyResource;
use App\Http\Resources\RosterPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class PartyController extends Controller
{
    public function index(PartyPageRequest $request, ReadParties $parties): JsonResponse
    {
        $page = $parties->page($request->user()->guild, $request->kind(), $request->pageSize(), $request->pageCursor());

        return RosterPage::response($page, PartyResource::collection($page->items()));
    }

    public function show(Request $request, ReadParties $parties, string $id): PartyResource
    {
        return new PartyResource($parties->find($request->user()->guild, $id));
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
            firstPartySize: $request->firstPartySize(),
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
            firstPartySize: $request->firstPartySize(),
            siegeParties: $request->validated('siege_parties'),
        ));
    }

    public function destroy(Request $request, ManageParty $parties, string $id): Response
    {
        $parties->delete($request->user()->guild, $id);

        return response()->noContent();
    }
}
