<?php

namespace App\Actions\Guild;

use App\Models\Guild;

final class RefreshAchievementBoard
{
    public function __construct(private UpgradeHall $upgrades, private TrackAchievements $achievements) {}

    public function handle(Guild $guild): array
    {
        $guild = $this->upgrades->completeDue($guild);

        return ['achievements' => $this->achievements->record($guild), 'selected_title' => $guild->achievement_title];
    }
}
