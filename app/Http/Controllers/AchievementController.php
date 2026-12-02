<?php

namespace App\Http\Controllers;

use App\Actions\Guild\TrackAchievements;
use App\Actions\Guild\UpgradeHall;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class AchievementController extends Controller
{
    public function index(Request $request, TrackAchievements $achievements, UpgradeHall $upgrades): JsonResponse
    {
        $guild = $upgrades->completeDue($request->user()->guild()->firstOrFail());
        $achievements->record($guild);

        return response()->json(['data' => $achievements->board($guild)]);
    }

    public function selectTitle(Request $request, TrackAchievements $achievements): JsonResponse
    {
        $code = $request->validate(['code' => ['present', 'nullable', 'string', 'max:64']])['code'];
        $guild = $request->user()->guild()->firstOrFail();
        $achievements->selectTitle($guild, $code);

        return response()->json(['data' => ['selected_title' => $guild->achievement_title]]);
    }
}
