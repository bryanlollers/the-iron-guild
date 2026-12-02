<?php

namespace App\Actions\Guild;

use App\Models\Guild;
use App\Models\GuildActivity;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;

/** The guild's activity feed, newest first, after finishing any due Hall upgrade so it is recorded. */
final class ListGuildActivity
{
    public function __construct(private readonly UpgradeHall $upgrades) {}

    /** @return CursorPaginator<int, GuildActivity> */
    public function handle(Guild $guild, int $pageSize, ?Cursor $cursor): CursorPaginator
    {
        return $this->upgrades->completeDue($guild)->activities()->orderByDesc('id')->cursorPaginate($pageSize, cursor: $cursor);
    }
}
