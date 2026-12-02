<?php

namespace App\Http\Controllers;

use App\Actions\Guild\ManageResearch;
use App\Http\Requests\StartResearchRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ResearchController extends Controller
{
    public function index(Request $request, ManageResearch $research): JsonResponse
    {
        return response()->json(['data' => $research->board($request->user()->guild()->firstOrFail())]);
    }

    public function store(StartResearchRequest $request, ManageResearch $research): JsonResponse
    {
        $guild = $request->user()->guild()->firstOrFail();
        $research->start($guild, $request->validated('code'), $request->rank());

        return response()->json(['data' => $research->board($guild->refresh())]);
    }
}
