<?php

namespace App\Game\Roster;

/** The encounter type a saved party is organized for. */
enum PartyKind: string
{
    case Quest = 'quest';
    case Raid = 'raid';
    case Siege = 'siege';

    public static function forEncounter(bool $raid, bool $siege): self
    {
        return match (true) {
            $siege => self::Siege,
            $raid => self::Raid,
            default => self::Quest,
        };
    }
}
