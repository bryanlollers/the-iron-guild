<?php

namespace App\Actions\Expeditions;

use App\Models\Expedition;
use App\Models\Guild;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;

final class ListExpeditions
{
    public static function orderColumn(?string $status): string
    {
        return $status === Expedition::COMPLETED ? 'completion_order' : 'started_at';
    }

    /** @return CursorPaginator<int, Expedition> */
    public function handle(Guild $guild, ?string $status, int $pageSize, ?Cursor $cursor): CursorPaginator
    {
        $query = $guild->expeditions()->currentRuleset();
        if ($status !== null) {
            $query->where('status', $status);
        }
        if ($status === Expedition::COMPLETED) {
            $query->select('expeditions.*')->selectRaw('COALESCE(completed_at, started_at) as completion_order');
        }

        return $query->orderByDesc(self::orderColumn($status))->orderByDesc('id')
            ->cursorPaginate($pageSize, cursor: $cursor);
    }
}
