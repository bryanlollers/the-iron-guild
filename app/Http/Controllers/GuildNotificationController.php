<?php

namespace App\Http\Controllers;

use App\Actions\Guild\GuildNotifications;
use App\Actions\Guild\ManageResearch;
use App\Actions\Guild\UpgradeHall;
use App\Actions\Roster\RecruitmentBoard;
use App\Actions\Workshop\ManageWorkshop;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class GuildNotificationController extends Controller
{
    public function index(Request $request, GuildNotifications $notifications, UpgradeHall $hall, ManageResearch $research, ManageWorkshop $workshop, RecruitmentBoard $recruitment): JsonResponse
    {
        $guild = $request->user()->guild()->firstOrFail();
        $guild = $research->completeDue($hall->completeDue($guild));
        $workshop->completeDue($guild);
        if ($guild->recruitment_refresh_at !== null && ! $guild->recruitment_refresh_at->isFuture()) {
            $recruitment->offers($guild);
        }

        return response()->json(['data' => $notifications->inbox($guild->refresh())]);
    }

    public function markRead(Request $request, GuildNotifications $notifications): Response
    {
        $input = $request->validate([
            'id' => ['required_without:through_id', 'prohibits:through_id,through_at,sections', 'integer', 'min:1'],
            'through_id' => ['required_without:id', 'integer', 'min:0'],
            'through_at' => ['required_with:through_id', 'date_format:Y-m-d H:i:s'],
            'sections' => ['sometimes', 'required', 'array', 'max:7'],
            'sections.*' => ['required', 'in:hall,workshop,expeditions,raids,recruitment,roster,achievements'],
        ]);
        $notifications->markRead($request->user()->guild()->firstOrFail(), $input['id'] ?? null,
            $input['through_id'] ?? null, $input['through_at'] ?? null, $input['sections'] ?? null);

        return response()->noContent();
    }
}
