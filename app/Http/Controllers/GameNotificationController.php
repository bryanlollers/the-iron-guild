<?php

namespace App\Http\Controllers;

use App\Actions\Notifications\GameNotification;
use App\Actions\Notifications\ShowInbox;
use App\Http\Requests\MarkNotificationsReadRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class GameNotificationController extends Controller
{
    public function index(Request $request, ShowInbox $inbox): JsonResponse
    {
        return response()->json(['data' => $inbox->handle($request->user()->guild()->firstOrFail())]);
    }

    public function markRead(MarkNotificationsReadRequest $request, GameNotification $notifications): Response
    {
        $notifications->markRead(
            $request->user()->guild()->firstOrFail(),
            $request->validated('id'),
            $request->validated('through_id'),
            $request->validated('through_at'),
            $request->sections(),
        );

        return response()->noContent();
    }
}
