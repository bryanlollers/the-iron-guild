<?php

namespace App\Http\Controllers;

use App\Actions\Guild\RefreshAchievementBoard;
use App\Actions\Guild\TrackAchievements;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AchievementController extends Controller
{
    public function index(Request $request, RefreshAchievementBoard $board): JsonResponse
    {
        return response()->json(['data' => $board->handle($request->user()->guild()->firstOrFail())]);
    }

    public function selectTitle(Request $request, TrackAchievements $achievements): JsonResponse
    {
        $code = $request->validate(['code' => ['present', 'nullable', 'string', 'max:64']])['code'];
        $guild = $request->user()->guild()->firstOrFail();
        $achievements->selectTitle($guild, $code);

        return response()->json(['data' => ['selected_title' => $guild->achievement_title]]);
    }
}
