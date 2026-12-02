<?php

namespace App\Actions\Notifications;

use App\Actions\Guild\ManageResearch;
use App\Actions\Guild\UpgradeHall;
use App\Actions\Roster\RecruitmentBoard;
use App\Actions\Workshop\ManageWorkshop;
use App\Models\Guild;

/** Finishes due timers and readiness checks that send notifications, so the inbox reflects them, then reads it. */
final class ShowInbox
{
    public function __construct(
        private readonly GameNotification $notifications,
        private readonly UpgradeHall $hall,
        private readonly ManageResearch $research,
        private readonly ManageWorkshop $workshop,
        private readonly RecruitmentBoard $recruitment,
    ) {}

    public function handle(Guild $guild): array
    {
        $guild = $this->research->completeDue($this->hall->completeDue($guild));
        $this->workshop->completeDue($guild);
        $this->recruitment->completeDue($guild);

        $guild->refresh();
        $this->hall->notifyIfReady($guild);

        return $this->notifications->inbox($guild);
    }
}
