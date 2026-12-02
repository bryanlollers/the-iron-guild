<?php

namespace App\Http\Controllers;

use App\Actions\Guild\RefreshAchievementBoard;
use App\Actions\Guild\TrackAchievements;
use App\Http\Requests\SelectTitleRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AchievementController extends Controller
{
    public function index(Request $request, RefreshAchievementBoard $board): JsonResponse
    {
        return response()->json(['data' => $board->handle($request->user()->guild()->firstOrFail())]);
    }

    public function selectTitle(SelectTitleRequest $request, TrackAchievements $achievements): JsonResponse
    {
        $guild = $request->user()->guild()->firstOrFail();
        $achievements->selectTitle($guild, $request->validated('code'));

        return response()->json(['data' => ['selected_title' => $guild->achievement_title]]);
    }
}
