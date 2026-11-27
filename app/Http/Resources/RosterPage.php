<?php

namespace App\Http\Resources;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Pagination\CursorPaginator;
use Illuminate\Support\Collection;

final class RosterPage
{
    public static function response(CursorPaginator $page, AnonymousResourceCollection|Collection $items): JsonResponse
    {
        return response()->json([
            'data' => $items,
            'meta' => ['next_cursor' => $page->nextCursor()?->encode()],
        ]);
    }
}
