<?php

namespace App\Game\Roster;

/** The encounter type a saved party is organized for. */
enum PartyKind: string
{
    case Quest = 'quest';
    case Raid = 'raid';
    case Siege = 'siege';

    public const int SLOTS_PER_PARTY = 4;

    public const int QUEST_PARTIES = 1;

    public const int RAID_PARTIES = 2;

    public const int SIEGE_PARTIES = 6;

    public function partyCount(): int
    {
        return match ($this) {
            self::Quest => self::QUEST_PARTIES,
            self::Raid => self::RAID_PARTIES,
            self::Siege => self::SIEGE_PARTIES,
        };
    }

    public function capacity(): int
    {
        return $this->partyCount() * self::SLOTS_PER_PARTY;
    }

    public static function forEncounter(bool $raid, bool $siege): self
    {
        return match (true) {
            $siege => self::Siege,
            $raid => self::Raid,
            default => self::Quest,
        };
    }
}
