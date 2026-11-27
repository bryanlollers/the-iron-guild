<?php

namespace App\Actions\Roster;

use App\Actions\Guild\GuildNotifications;
use App\Game\Guild\GuildConflict;
use App\Game\Roster\AdventurerClass;
use App\Game\Roster\AttributeTraits;
use App\Models\Guild;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

class RecruitmentBoard
{
    private const SIZE = 10;

    private const SPECIAL_SIZE = 2;

    private const REFRESH_SECONDS = 60 * 60;

    public function __construct(private readonly int $specialSlotChance = 10) {}

    private const NAMES = [
        'Alden Reed', 'Anwen March', 'Briar Fen', 'Cora Ash', 'Dain Mercer', 'Edda Flint',
        'Fenn Alder', 'Iona Vale', 'Jory Pike', 'Lark Rowan', 'Leif Wren', 'Mara Voss',
        'Nessa Thorn', 'Orin Hale', 'Rowan Beck', 'Sable Grey', 'Tamsin Ward', 'Ysra Holt',
    ];

    private const GIVEN_NAMES = [
        'Adela', 'Alaric', 'Alis', 'Alysanne', 'Astrid', 'Beren', 'Bran', 'Brynja',
        'Cadel', 'Cedric', 'Dagna', 'Delwyn', 'Edric', 'Elara', 'Elowen', 'Elspeth',
        'Ewan', 'Freya', 'Gareth', 'Gisla', 'Gwen', 'Hadrian', 'Hester', 'Isolde',
        'Kael', 'Kelda', 'Linnea', 'Lucan', 'Merryn', 'Niall', 'Oswin', 'Petra',
        'Roderick', 'Sabine', 'Soren', 'Thea', 'Torin', 'Una', 'Wulfric', 'Yvette',
    ];

    private const FAMILY_NAMES = [
        'Amberford', 'Blackbriar', 'Bramble', 'Copperbrook', 'Dunmere', 'Eastwatch',
        'Fairweather', 'Fernwick', 'Frostmere', 'Goldleaf', 'Hawthorne', 'Ironwood',
        'Kestrel', 'Moorland', 'Nightingale', 'Oakwell', 'Rook', 'Silverbrook',
        'Stonecross', 'Swiftwater', 'Underhill', 'Westmere', 'Whitethorn', 'Wolfsden',
    ];

    public function offers(Guild $guild, bool $refresh = false): array
    {
        return DB::transaction(function () use ($guild, $refresh): array {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->getKey());

            if ($refresh) {
                $guild->recruitment_refresh_at = now('UTC')->startOfSecond();
            }

            return [
                'offers' => $this->replenish($guild),
                'refresh_at' => $guild->recruitment_refresh_at->toISOString(),
            ];
        }, 3);
    }

    public function setLock(Guild $guild, string $offerId, bool $locked): void
    {
        DB::transaction(function () use ($guild, $offerId, $locked): void {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->getKey());
            $this->replenish($guild);
            $offer = $guild->recruitmentOffers()->findOrFail($offerId);

            if (($offer->lock_slot !== null) === $locked) {
                return;
            }

            if ($locked && $guild->recruitmentOffers()->whereNotNull('lock_slot')->exists()) {
                throw new GuildConflict('recruitment_lock_limit', 'Unlock your current candidate before locking another.');
            }

            $offer->lock_slot = $locked ? 1 : null;
            $offer->save();
        }, 3);
    }

    // Call under the guild row lock so listing, hiring, and upgrading agree on the current offers.
    public function replenish(Guild $guild): Collection
    {
        $now = now('UTC')->toImmutable()->startOfSecond();
        $nextHour = $now->addSeconds(self::REFRESH_SECONDS);
        $refreshAt = $guild->recruitment_refresh_at;
        $retiredNames = [];
        $rollSpecialSlots = false;
        if ($refreshAt === null || $refreshAt > $nextHour) {
            $rollSpecialSlots = $refreshAt === null;
            $guild->recruitment_refresh_at = $nextHour;
            $guild->recruitment_board_size = self::SIZE + $guild->researchEffect('recruit_count');
            $guild->save();
        } elseif ($refreshAt <= $now) {
            $rollSpecialSlots = true;
            $retiring = $guild->recruitmentOffers()->whereNull('lock_slot');
            $retiredNames = $retiring->pluck('name')->all();
            $retiring->delete();
            $elapsed = $now->getTimestamp() - $refreshAt->getTimestamp();
            $intervals = intdiv($elapsed, self::REFRESH_SECONDS) + 1;
            $guild->recruitment_refresh_at = $refreshAt->addSeconds($intervals * self::REFRESH_SECONDS);
            $guild->recruitment_board_size = self::SIZE + $guild->researchEffect('recruit_count');
            $guild->save();
            GuildNotifications::send($guild, 'recruitment:'.$guild->recruitment_refresh_at->getTimestamp(), 'recruitment',
                'Recruitment Refreshed', 'New candidates are available on the recruitment board.', '/recruitment');
        }

        $offers = $guild->recruitmentOffers()->orderBy('special_recruit')->orderBy('id')->get();
        $rosterNames = $guild->adventurers()->withTrashed()->pluck('name')->map(static fn (string $name): string => mb_strtolower($name))->all();
        $conflicts = $offers->filter(static fn ($offer): bool => in_array(mb_strtolower($offer->name), $rosterNames, true));
        $size = $guild->recruitment_board_size ?? self::SIZE;
        $specialCount = $offers->where('special_recruit', true)->count();
        $regularNeeded = max(0, $size - ($offers->count() - $specialCount));
        $specialNeeded = 0;
        if ($rollSpecialSlots) {
            $chance = min(100, $this->specialSlotChance + $guild->researchEffect('recruit_gold'));
            for ($slot = $specialCount; $slot < self::SPECIAL_SIZE; $slot++) {
                $specialNeeded += (int) (random_int(1, 100) <= $chance);
            }
        }
        if ($regularNeeded === 0 && $specialNeeded === 0 && $conflicts->isEmpty()) {
            return $offers;
        }

        $reserved = array_fill_keys([...$rosterNames, ...array_map(mb_strtolower(...), [...$offers->pluck('name')->all(), ...$retiredNames])], true);
        $names = array_filter($this->namePool(), static fn (string $name): bool => ! isset($reserved[mb_strtolower($name)]));
        $needed = $regularNeeded + $specialNeeded + $conflicts->count();
        // Keep the board replenishable after long-running guilds retire the original pool.
        for ($suffix = 2; count($names) < $needed; $suffix++) {
            foreach (self::FAMILY_NAMES as $family) {
                $name = 'Adventurer '.$family.' '.strtr((string) $suffix, '0123456789', 'ABCDEFGHIJ');
                if (! isset($reserved[mb_strtolower($name)])) {
                    $names[] = $name;
                }
            }
        }
        foreach ($conflicts as $offer) {
            $nameIndex = array_rand($names);
            $offer->name = $names[$nameIndex];
            $offer->save();
            unset($names[$nameIndex]);
        }
        $classes = AdventurerClass::cases();
        $hall = $guild->hall();

        for ($index = 0; $index < $regularNeeded + $specialNeeded; $index++) {
            $nameIndex = array_rand($names);
            $class = $classes[array_rand($classes)];
            $special = $index >= $regularNeeded;
            $baseFee = $hall->recruitmentBaseFee();
            $offers->push($guild->recruitmentOffers()->create([
                'name' => $names[$nameIndex],
                'class_code' => $class,
                'level' => $hall->recruitLevel(),
                'trait_codes' => $special ? AttributeTraits::rollSpecial($class) : AttributeTraits::roll($class),
                'cost_gold' => $special ? $baseFee * 2 : $baseFee,
                'special_recruit' => $special,
            ]));
            unset($names[$nameIndex]);
        }

        return $offers->sortBy('special_recruit')->values();
    }

    private function namePool(): array
    {
        $names = self::NAMES;
        foreach (self::GIVEN_NAMES as $given) {
            foreach (self::FAMILY_NAMES as $family) {
                $names[] = "$given $family";
            }
        }

        return $names;
    }
}
