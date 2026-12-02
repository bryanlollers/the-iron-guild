<?php

namespace App\Actions\Parties;

use App\Actions\Guild\UpgradeHall;
use App\Game\Combat\FormationType;
use App\Game\Guild\GuildConflict;
use App\Game\Guild\GuildHall;
use App\Game\Roster\PartyKind;
use App\Models\Adventurer;
use App\Models\Guild;
use App\Models\Party;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ManageParty
{
    public function __construct(private UpgradeHall $upgrades) {}

    public function save(Guild $guild, ?string $partyId, string $name, array $memberIds, ?string $kind = null, ?string $formationType = null, ?string $secondFormation = null, ?int $firstPartySize = null, ?array $siegeParties = null): Party
    {
        return DB::transaction(function () use ($guild, $partyId, $name, $memberIds, $kind, $formationType, $secondFormation, $firstPartySize, $siegeParties): Party {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->getKey());
            $guild = $this->upgrades->completeDue($guild);
            $party = $partyId === null
                ? $guild->parties()->make()
                : $guild->parties()->findOrFail($partyId);

            $this->ensureIdle($party);

            $party->kind = $party->exists ? $party->kind : PartyKind::from($kind ?? PartyKind::Quest->value);
            if ($party->kind === PartyKind::Raid && $guild->hall()->level < GuildHall::RAID_UNLOCK_LEVEL) {
                throw new GuildConflict('raids_locked', 'Raid groups unlock at Guild Hall level '.GuildHall::RAID_UNLOCK_LEVEL.'.');
            }
            if ($party->kind === PartyKind::Siege && $guild->hall()->level < GuildHall::MAX_LEVEL) {
                throw new GuildConflict('siege_locked', 'Siege Groups unlock at the maximum Guild Hall level.');
            }
            if (($party->kind === PartyKind::Siege) !== ($siegeParties !== null)) {
                throw ValidationException::withMessages(['siege_parties' => 'Only Siege Groups use the six-party lineup.']);
            }
            if ($siegeParties !== null) {
                foreach ($siegeParties as $partyIndex => $siegeParty) {
                    foreach ($siegeParty['member_ids'] as $slot => $memberId) {
                        $memberIds[$partyIndex * PartyKind::SLOTS_PER_PARTY + $slot] = $memberId;
                    }
                }
                if ($memberIds === []) {
                    throw ValidationException::withMessages(['siege_parties' => 'Choose at least one adventurer.']);
                }
            }
            if ($party->kind === PartyKind::Quest && count($memberIds) > PartyKind::Quest->capacity()) {
                throw ValidationException::withMessages(['member_ids' => 'Quest parties can have at most four adventurers.']);
            }

            if ($guild->adventurers()->whereKey($memberIds)->count() !== count($memberIds)) {
                throw ValidationException::withMessages(['member_ids' => 'Choose adventurers from your guild roster.']);
            }

            if ($secondFormation !== null && ($party->kind !== PartyKind::Raid || $firstPartySize === null
                || $firstPartySize > count($memberIds) || count($memberIds) - $firstPartySize > PartyKind::SLOTS_PER_PARTY)) {
                throw ValidationException::withMessages(['member_ids' => 'A split raid group can have up to four adventurers in each party.']);
            }
            if (($party->kind === PartyKind::Raid && $secondFormation === null) || ($secondFormation === null && $firstPartySize !== null)) {
                throw ValidationException::withMessages(['second_formation_type' => 'Choose two four-slot parties and a formation for each.']);
            }
            $siegeFormations = $siegeParties === null ? null : array_column($siegeParties, 'formation_type');
            foreach ([$formationType, $secondFormation, ...($siegeFormations ?? [])] as $selection) {
                if ($selection !== null && ($rank = FormationType::from($selection)->requiredRank()) > $guild->formationDrillsRank()) {
                    throw new GuildConflict('formation_locked', 'Complete Formation Drills Rank '.['I', 'II', 'III'][$rank - 1].' to unlock this formation.');
                }
            }

            $party->second_formation_type = $secondFormation;
            $party->siege_formations = $siegeFormations;
            $party->name = $name;
            if ($formationType !== null) {
                $party->formation_type = $formationType;
            }
            $party->save();

            $this->replaceLineup($guild, $party, $memberIds, $firstPartySize);

            return $party->load(['members.equipment.definition', 'members.guild']);
        }, 3);
    }

    public function delete(Guild $guild, string $partyId): void
    {
        DB::transaction(function () use ($guild, $partyId): void {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->getKey());
            $party = $guild->parties()->findOrFail($partyId);
            $this->ensureIdle($party);
            $this->removeParty($guild, $party);
        }, 3);
    }

    // Called by dismissal while holding the guild row lock.
    public function removeAdventurer(Guild $guild, Adventurer $adventurer): void
    {
        foreach ($adventurer->parties()->with('members')->get() as $party) {
            $this->ensureIdle($party);
            $remaining = $party->members->except($adventurer->getKey())->modelKeys();
            if ($remaining === []) {
                $this->removeParty($guild, $party);
            } elseif ($party->second_formation_type !== null || $party->kind === PartyKind::Siege) {
                $party->members()->detach($adventurer->getKey());
            } else {
                $this->replaceLineup($guild, $party, $remaining);
            }
        }
    }

    private function replaceLineup(Guild $guild, Party $party, array $memberIds, ?int $firstPartySize = null): void
    {
        // Replace the lineup as a unit so slot changes cannot collide with the old order.
        $party->members()->detach();
        $lineup = [];
        foreach ($memberIds as $index => $memberId) {
            $lineup[$memberId] = ['guild_id' => $guild->getKey(), 'slot' => $firstPartySize !== null && $index >= $firstPartySize ? PartyKind::SLOTS_PER_PARTY + 1 + $index - $firstPartySize : $index + 1];
        }
        $party->members()->attach($lineup);
    }

    private function removeParty(Guild $guild, Party $party): void
    {
        $guild->expeditions()->where('party_id', $party->id)->update(['party_id' => null]);
        $party->delete();
    }

    private function ensureIdle(Party $party): void
    {
        if ($party->exists && $party->pendingExpeditions()->exists()) {
            throw new GuildConflict('party_locked', 'The party is away on an expedition.');
        }
    }
}
