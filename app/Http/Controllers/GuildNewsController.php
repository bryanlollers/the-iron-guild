<?php

namespace App\Http\Controllers;

use App\Actions\Documentation\PlayerDocuments;
use Illuminate\Http\JsonResponse;

class GuildNewsController extends Controller
{
    public function show(PlayerDocuments $documents): JsonResponse
    {
        return response()->json([
            'data' => [
                'html' => $documents->guildNews(),
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
