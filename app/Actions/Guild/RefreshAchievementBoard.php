<?php

namespace App\Actions\Guild;

use App\Models\Guild;

final class RefreshAchievementBoard
{
    public function __construct(private UpgradeHall $upgrades, private TrackAchievements $achievements) {}

    public function handle(Guild $guild): array
    {
        $guild = $this->upgrades->completeDue($guild);
        $this->achievements->record($guild);

        return $this->achievements->board($guild);
    }
}
