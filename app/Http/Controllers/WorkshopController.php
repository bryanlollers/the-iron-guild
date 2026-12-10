<?php

namespace App\Http\Controllers;

use App\Actions\Workshop\ExchangeSiegeSigils;
use App\Actions\Workshop\FindMaterialSources;
use App\Actions\Workshop\ManageWorkshop;
use App\Http\Requests\ExchangeSiegeSigilsRequest;
use App\Http\Requests\MaterialSourcesRequest;
use App\Http\Requests\StartWorkshopJobRequest;
use App\Http\Requests\WorkshopBoardRequest;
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

    public function materialSources(MaterialSourcesRequest $request, FindMaterialSources $sources): JsonResponse
    {
        return response()->json(['data' => $sources->handle($request->user()->guild()->firstOrFail(), $request->validated('material'))]);
    }

    public function index(WorkshopBoardRequest $request, ManageWorkshop $workshop): JsonResponse
    {
        return response()->json(['data' => $workshop->board(
            $request->user()->guild()->firstOrFail(), $request->level(), $request->readyOnly(),
        )]);
    }

    public function cancel(Request $request, string $job, ManageWorkshop $workshop): JsonResponse
    {
        return response()->json(['data' => $workshop->cancel($request->user()->guild, $job)->summary()]);
    }

    public function activeJob(Request $request, ManageWorkshop $workshop): JsonResponse
    {
        return response()->json(['data' => $workshop->activeJob($request->user()->guild()->firstOrFail())]);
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
