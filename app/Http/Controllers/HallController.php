<?php

namespace App\Http\Controllers;

use App\Actions\Guild\UpgradeHall;
use App\Http\Requests\UpgradeHallRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class HallController extends Controller
{
    public function show(Request $request, UpgradeHall $upgrade): JsonResponse
    {
        return response()->json(['data' => $upgrade->completeDue($request->user()->guild()->firstOrFail())->hallSummary()]);
    }

    public function upgrade(UpgradeHallRequest $request, UpgradeHall $upgrade): JsonResponse
    {
        $hall = $upgrade->handle($request->user()->guild, (int) $request->validated('target_level'));

        return response()->json(['data' => $hall]);
    }
}
