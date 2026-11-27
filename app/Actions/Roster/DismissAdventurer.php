<?php

namespace App\Actions\Roster;

use App\Actions\Parties\ManageParty;
use App\Game\Guild\GuildConflict;
use App\Models\Guild;
use Illuminate\Support\Facades\DB;

final class DismissAdventurer
{
    public function __construct(private ManageParty $parties) {}

    public function handle(Guild $guild, string $adventurerId): void
    {
        DB::transaction(function () use ($guild, $adventurerId): void {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->getKey());
            $adventurer = $guild->adventurers()->findOrFail($adventurerId);
            if ($adventurer->parties()->has('pendingExpeditions')->exists()) {
                throw new GuildConflict('adventurer_busy', 'An adventurer away on an expedition cannot be dismissed.');
            }
            if (! $guild->adventurers()->where('id', '!=', $adventurer->getKey())->exists()) {
                throw new GuildConflict('last_adventurer', 'Your guild must keep at least one adventurer. Recruit another before dismissing this one.');
            }
            $adventurer->equipment()->update(['equipped_adventurer_id' => null]);
            $this->parties->removeAdventurer($guild, $adventurer);
            $adventurer->delete();
            $guild->recordActivity('adventurer_dismissed', "{$adventurer->name} was dismissed from the guild.");
        }, 3);
    }
}
