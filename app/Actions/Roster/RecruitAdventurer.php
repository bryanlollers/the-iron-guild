<?php

namespace App\Actions\Roster;

use App\Actions\Guild\TrackAchievements;
use App\Actions\Guild\UpgradeHall;
use App\Game\Guild\GuildConflict;
use App\Game\Roster\Progression;
use App\Models\Adventurer;
use App\Models\Guild;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecruitAdventurer
{
    public function __construct(private RecruitmentBoard $board, private TrackAchievements $achievements, private UpgradeHall $upgrades) {}

    public function handle(Guild $guild, string $offerId, string $name): Adventurer
    {
        return DB::transaction(function () use ($guild, $offerId, $name): Adventurer {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->getKey());
            $guild = $this->upgrades->completeDue($guild);
            $this->board->replenish($guild);
            $offer = $guild->recruitmentOffers()->findOrFail($offerId);

            if ($guild->adventurers()->count() >= $guild->rosterCapacity()) {
                throw new GuildConflict('roster_full', 'The roster is full. Upgrade the Guild Hall to recruit more adventurers.');
            }

            $fee = $offer->hiringFee();
            if ($guild->gold < $fee) {
                throw new GuildConflict('insufficient_gold', 'The guild cannot afford this recruit.');
            }

            $normalized = mb_strtolower($name);
            if ($guild->adventurers()->withTrashed()->pluck('name')
                ->contains(static fn (string $existing): bool => mb_strtolower($existing) === $normalized)) {
                throw ValidationException::withMessages(['name' => 'This name has already been used in your guild.']);
            }

            $adventurer = $guild->adventurers()->make([
                'name' => $name,
                'class_code' => $offer->class_code,
            ]);
            $adventurer->xp = Progression::xpForLevel($offer->level);
            $adventurer->trait_codes = $offer->trait_codes ?? [];
            $adventurer->special_recruit = $offer->special_recruit;
            $adventurer->save();

            $guild->gold -= $fee;
            $guild->save();
            $offer->delete();
            $this->board->replenish($guild);

            $guild->recordActivity('adventurer_recruited', "{$adventurer->name} joined the guild as a ".ucfirst($adventurer->class_code->value).'.');
            $this->achievements->record($guild, 'Roster');

            return $adventurer;
        }, 3);
    }
}
