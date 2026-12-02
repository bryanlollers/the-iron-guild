<?php

namespace App\Actions\Roster;

use App\Actions\Guild\UpgradeHall;
use App\Models\Adventurer;
use App\Models\Guild;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;

/** Roster reads: adventurers with their equipment and busy state, after finishing any due Hall upgrade. */
final class ReadRoster
{
    public function __construct(private readonly UpgradeHall $upgrades) {}

    /** @return CursorPaginator<int, Adventurer> */
    public function page(Guild $guild, int $pageSize, ?Cursor $cursor): CursorPaginator
    {
        return $this->adventurers($guild)->orderBy('id')->cursorPaginate($pageSize, cursor: $cursor);
    }

    public function find(Guild $guild, string $id): Adventurer
    {
        return $this->adventurers($guild)->findOrFail($id);
    }

    private function adventurers(Guild $guild): HasMany
    {
        return $this->upgrades->completeDue($guild)->adventurers()->with('equipment.definition')->withBusy();
    }
}
