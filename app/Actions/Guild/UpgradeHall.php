<?php

namespace App\Actions\Guild;

use App\Actions\Notifications\GameNotification;
use App\Actions\Notifications\NotificationSection;
use App\Game\Guild\GuildConflict;
use App\Game\Guild\GuildHall;
use App\Models\Guild;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class UpgradeHall
{
    public function __construct(private TrackAchievements $achievements) {}

    public function handle(Guild $guild, int $target): array
    {
        return DB::transaction(function () use ($guild, $target): array {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->getKey());
            $this->finishDueUpgrade($guild);
            $hall = $guild->hallSummary();

            if ($target === $hall['level'] && $target > 1) {
                return $hall;
            }

            $upgrade = $hall['next_upgrade'];

            if ($upgrade === null && $target > $hall['level']) {
                throw new GuildConflict('hall_at_max_level', 'The Guild Hall is already at its maximum level.');
            }

            if ($upgrade === null || $target !== $upgrade['target_level']) {
                throw ValidationException::withMessages(['target_level' => 'Choose the next Guild Hall level.']);
            }

            if ($guild->hall_upgrade_due_at !== null) {
                return $hall;
            }

            if (array_any($upgrade['requirements'], static fn (array $requirement): bool => ! $requirement['met'])) {
                throw new GuildConflict('hall_requirements_unmet', 'Meet the Guild Hall upgrade requirements first.');
            }

            if ($guild->gold < $upgrade['cost_gold']) {
                throw new GuildConflict('insufficient_gold', 'The guild cannot afford this upgrade.');
            }

            $guild->gold -= $upgrade['cost_gold'];
            $guild->hall_upgrade_due_at = now('UTC')->startOfSecond()->addSeconds($upgrade['duration_seconds']);
            $guild->save();
            $guild->recordActivity('hall_upgrade_started', "Construction began on Guild Hall level $target.");

            return $guild->hallSummary();
        }, 3);
    }

    /** Notify once per level when the next upgrade's gold and requirements are all met. */
    public function notifyIfReady(Guild $guild): void
    {
        if ($guild->hall_upgrade_due_at !== null || $guild->hall_level >= GuildHall::MAX_LEVEL) {
            return;
        }
        $target = $guild->hall_level + 1;
        $key = "hall-ready:$target";
        if (GameNotification::wasSent($guild, $key)) {
            return;
        }
        $upgrade = $guild->hallSummary()['next_upgrade'];
        if ($upgrade !== null && $guild->gold >= $upgrade['cost_gold']
            && array_all($upgrade['requirements'], static fn (array $requirement): bool => $requirement['met'])) {
            GameNotification::send($guild, $key, NotificationSection::Hall, 'Guild Hall Upgrade Ready', "All requirements for Level $target are met.", '/guild/hall');
        }
    }

    public function completeDue(Guild $guild): Guild
    {
        if ($guild->hall_upgrade_due_at === null || $guild->hall_upgrade_due_at->isFuture()) {
            return $guild;
        }

        return DB::transaction(function () use ($guild): Guild {
            $current = Guild::query()->lockForUpdate()->findOrFail($guild->getKey());
            $this->finishDueUpgrade($current);

            return $current;
        }, 3);
    }

    private function finishDueUpgrade(Guild $guild): void
    {
        if ($guild->hall_upgrade_due_at === null || $guild->hall_upgrade_due_at->isFuture()) {
            return;
        }

        $guild->hall_level++;
        $guild->hall_upgrade_due_at = null;
        $guild->save();
        $guild->recruitmentOffers()->whereNull('lock_slot')->delete();
        $guild->recordActivity('hall_upgrade_completed', "The Guild Hall reached level {$guild->hall_level}.");
        GameNotification::send($guild, "hall-complete:{$guild->hall_level}", NotificationSection::Hall,
            'Guild Hall Upgrade Complete', "The Guild Hall reached Level {$guild->hall_level}.", '/guild/hall');
        $this->achievements->record($guild, 'Hall');
        if ($guild->hall_level === GuildHall::MAX_LEVEL) {
            $this->achievements->record($guild, 'Roster');
        }
    }
}
