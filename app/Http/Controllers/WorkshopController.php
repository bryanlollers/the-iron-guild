<?php

namespace App\Http\Controllers;

use App\Actions\Workshop\ExchangeSiegeSigils;
use App\Actions\Workshop\FindMaterialSources;
use App\Actions\Workshop\ManageWorkshop;
use App\Http\Requests\ExchangeSiegeSigilsRequest;
use App\Http\Requests\StartWorkshopJobRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WorkshopController extends Controller
{
    public function sigilExchange(Request $request, ExchangeSiegeSigils $exchange): JsonResponse
    {
        return response()->json(['data' => $exchange->catalog($request->user()->guild()->firstOrFail())]);
    }

    public function exchangeSigils(ExchangeSiegeSigilsRequest $request, ExchangeSiegeSigils $exchange): JsonResponse
    {
        $result = $exchange->handle($request->user()->guild, $request->validated('item_code'), $request->validated('request_key'));

        return response()->json(['data' => ['balance' => $result['balance'], 'item' => $result['item']]], $result['created'] ? 201 : 200);
    }

    public function materialSources(Request $request, FindMaterialSources $sources): JsonResponse
    {
        $code = $request->validate(['material' => ['required', 'string', 'max:80']])['material'];

        return response()->json(['data' => $sources->handle($request->user()->guild()->firstOrFail(), $code)]);
    }

    public function index(Request $request, ManageWorkshop $workshop): JsonResponse
    {
        $query = $request->validate([
            // Levels above the guild's forge cap are clamped to it by the board.
            'level' => ['sometimes', 'required', 'integer', 'min:1'],
            'ready' => ['sometimes', 'boolean'],
        ]);
        $level = isset($query['level']) ? (int) $query['level'] : null;

        return response()->json(['data' => $workshop->board(
            $request->user()->guild()->firstOrFail(), $level, (bool) ($query['ready'] ?? false),
        )]);
    }

    public function cancel(Request $request, string $job, ManageWorkshop $workshop): JsonResponse
    {
        return response()->json(['data' => $workshop->cancel($request->user()->guild, $job)->summary()]);
    }

    public function moveUp(Request $request, string $job, ManageWorkshop $workshop): JsonResponse
    {
        return response()->json(['data' => $workshop->moveUp($request->user()->guild, $job)->summary()]);
    }

    public function store(StartWorkshopJobRequest $request, ManageWorkshop $workshop): JsonResponse
    {
        $job = $workshop->start($request->user()->guild, $request->safe()->except('request_key'), $request->validated('request_key'));

        return response()->json(['data' => $job->summary()], $job->wasRecentlyCreated ? 201 : 200);
    }
}
