<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

class GuildNewsController extends Controller
{
    public function show(): JsonResponse
    {
        $path = base_path('docs/player/GUILD_NEWS.md');

        $markdown = File::isFile($path)
            ? File::get($path)
            : '';

        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        return response()->json([
            'data' => [
                'html' => $html,
            ],
        ])->header('Cache-Control', 'no-store');
    }
}
