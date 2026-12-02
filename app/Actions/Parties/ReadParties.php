<?php

namespace App\Actions\Parties;

use App\Game\Roster\PartyKind;
use App\Models\Guild;
use App\Models\Party;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\Cursor;
use Illuminate\Pagination\CursorPaginator;

/** Saved lineup reads: parties with their members' equipment and whether a pending expedition locks them. */
final class ReadParties
{
    /** @return CursorPaginator<int, Party> */
    public function page(Guild $guild, PartyKind $kind, int $pageSize, ?Cursor $cursor): CursorPaginator
    {
        return $this->parties($guild)->where('kind', $kind)->orderBy('id')->cursorPaginate($pageSize, cursor: $cursor);
    }

    public function find(Guild $guild, string $id): Party
    {
        return $this->parties($guild)->findOrFail($id);
    }

    private function parties(Guild $guild): HasMany
    {
        return $guild->parties()->with(['members.equipment.definition', 'members.guild'])->withExists('pendingExpeditions as locked');
    }
}
