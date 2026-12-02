<?php

namespace App\Actions\Notifications;

/** The inbox category a game notification is filed under; drives unread badges and section mark-as-read. */
enum NotificationSection: string
{
    case Hall = 'hall';
    case Workshop = 'workshop';
    case Expeditions = 'expeditions';
    case Raids = 'raids';
    case Recruitment = 'recruitment';
    case Roster = 'roster';
    case Achievements = 'achievements';

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
