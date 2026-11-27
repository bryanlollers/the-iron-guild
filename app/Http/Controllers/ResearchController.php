<?php

namespace App\Http\Controllers;

use App\Actions\Guild\ManageResearch;
use App\Game\Guild\ResearchCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ResearchController extends Controller
{
    public function index(Request $request, ManageResearch $research): JsonResponse
    {
        return response()->json(['data' => $research->board($request->user()->guild()->firstOrFail())]);
    }

    public function store(Request $request, ManageResearch $research): JsonResponse
    {
        $input = $request->validate([
            'code' => ['required', Rule::in(array_keys(ResearchCatalog::PROJECTS))],
            'rank' => ['required', 'integer', 'between:1,3'],
        ]);
        $guild = $request->user()->guild()->firstOrFail();
        $research->start($guild, $input['code'], (int) $input['rank']);

        return response()->json(['data' => $research->board($guild->refresh())]);
    }
}
