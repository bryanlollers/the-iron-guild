<?php

namespace App\Actions\Guild;

use App\Actions\Notifications\GameNotification;
use App\Actions\Notifications\NotificationSection;
use App\Game\DungeonMode;
use App\Game\Guild\GuildHall;
use App\Game\Roster\Progression;
use App\Game\SiegeCatalog;
use App\Game\WorldCatalog;
use App\Models\Guild;
use App\Models\Quest;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TrackAchievements
{
    private const RAID_NAMES = [
        'bellkeeper' => ['Ring the Belfry', 'Silence the Drowned Bell'],
        'slag-foreman' => ['Stoke the Buried Forge', 'Break the Slag Foreman'],
        'husk-herald' => ['Reclaim the Harvest', 'Banish the Husk Herald'],
        'ossuary-abbot' => ['Walk Among the Bones', 'Lay the Abbot to Rest'],
        'veil-duelist' => ['Raise the Curtain', 'The Duelist’s Final Act'],
        'copper-justice' => ['Face the Tribunal', 'Overturn the Copper Verdict'],
        'graft-prince' => ['Down in the Orchard', 'Uproot the Graft Prince'],
        'spindle-queen' => ['Enter the Silken Vault', 'Cut the Queen’s Threads'],
        'basalt-judge' => ['Enter the Basalt Court', 'Judgment Overturned'],
        'hollow-sovereign' => ['Open the Iron Sepulchre', 'Unseat the Hollow Sovereign'],
    ];

    private const TITLES = [
        'hall-30' => 'Guildmaster of the Iron Hall',
        'normal-dungeons' => 'Dungeon Delver',
        'hard-dungeons' => 'Conqueror of the Deep',
        'guild-scholar' => 'Guild Scholar',
        'masterwork' => 'Master Artisan',
        'crown-fallen-iron-earned' => 'The Iron Guild',
    ];

    /** Survival achievements awarded at settlement, by code. */
    private const SURVIVAL = ['back-together' => 'Back Together', 'eight-strong' => 'Eight Strong'];

    public function record(Guild $guild, ?string $category = null): array
    {
        $evaluation = $this->evaluate($guild, $category);
        foreach ($evaluation['new'] as $entry) {
            if (DB::table('guild_achievements')->insertOrIgnore($entry['award']) > 0) {
                GameNotification::send($guild, 'achievement:'.$entry['award']['code'], NotificationSection::Achievements,
                    'Achievement Unlocked', $entry['name'], '/guild/hall?tab=achievements');
            }
        }

        return $evaluation['achievements'];
    }

    /** @return array{achievements: list<array<string, mixed>>, new: list<array{award: array<string, mixed>, name: string}>} */
    private function evaluate(Guild $guild, ?string $category): array
    {
        $earned = DB::table('guild_achievements')->where('guild_id', $guild->id)->pluck('earned_at', 'code');
        $achievements = [];
        $new = [];
        $add = function (string $code, string $name, string $category, string $description, int $target, int $value, ?string $date = null, ?string $dungeon = null, ?string $mode = null) use ($guild, $earned, &$achievements, &$new): void {
            $completed = $earned[$code] ?? null;
            if ($completed === null && $value >= $target) {
                $completed = $date ?? now('UTC')->toDateTimeString();
                $new[] = ['award' => ['guild_id' => $guild->id, 'code' => $code, 'earned_at' => $completed], 'name' => $name];
            }
            $achievements[] = [
                'code' => $code, 'name' => $name, 'category' => $category, 'description' => $description,
                'target' => $target, 'progress' => $completed === null ? min($target, $value) : $target,
                'earned_at' => $completed === null ? null : CarbonImmutable::parse($completed, 'UTC')->toISOString(),
                'dungeon' => $dungeon, 'mode' => $mode, 'title' => self::TITLES[$code] ?? null,
            ];
        };

        if ($category === null || $category === 'Hall') {
            foreach ([5 => 'A Place to Call Home', 10 => 'Built to Last I', 20 => 'Built to Last II', 30 => 'Built to Last III'] as $level => $name) {
                $add("hall-$level", $name, 'Hall', "Reach Guild Hall Level $level.", $level, $guild->hall_level);
            }
        }
        if ($category === null || $category === 'Roster') {
            $add('ten-recruits', 'Ten Under One Banner', 'Roster', 'Have ten adventurers on the roster at once.', 10, $guild->adventurers()->count());
            $veterans = GuildHall::questCap($guild->hall_level) === Progression::MAX_LEVEL
                ? $guild->adventurers()->where('xp', '>=', Progression::xpForLevel(Progression::MAX_LEVEL))->count() : 0;
            $add('veteran-company', 'The Veteran Company', 'Roster', 'Have ten Level 60 adventurers on the roster at once.', 10, $veterans);
            $special = $guild->adventurers()->withTrashed()->where('special_recruit', true)->exists();
            $add('special-recruit', 'An Exceptional Find', 'Roster', 'Hire a Special Recruit.', 1, (int) $special);
        }
        if ($category === null || $category === 'Expeditions') {
            $wins = $guild->expeditions()->victorious()
                ->groupBy('quest_code')->selectRaw('quest_code, MIN(completed_at) AS first_clear')
                ->pluck('first_clear', 'quest_code');
            $questWins = $wins->only(Quest::query()->whereNull('raid_hall_level')->pluck('code')->all())->sort()->values();
            $add('first-contract', 'First Contract', 'Quests', 'Win a quest expedition.', 1, $questWins->count(), $questWins[0] ?? null);
            foreach ([10, 30, 60] as $index => $target) {
                $add("roads-$target", 'Roads Well Traveled '.['I', 'II', 'III'][$index], 'Quests', "Win $target different quests.", $target, $questWins->count(), $questWins[$target - 1] ?? null);
            }

            $normal = $hard = [];
            foreach (WorldCatalog::read('dungeon_bosses') as $boss) {
                if (! isset(self::RAID_NAMES[$boss['code']])) {
                    continue;
                }
                [$normalName, $hardName] = self::RAID_NAMES[$boss['code']];
                $code = 'raid-'.$boss['code'];
                $normalDate = $wins[$code] ?? null;
                $hardDate = $wins[DungeonMode::hardCode($code)] ?? null;
                if ($normalDate !== null) {
                    $normal[] = $normalDate;
                }
                if ($hardDate !== null) {
                    $hard[] = $hardDate;
                }
                $add($code, $normalName, 'Raids', 'Win this dungeon on Normal.', 1, (int) ($normalDate !== null), $normalDate, $boss['dungeon'], 'Normal');
                $add(DungeonMode::hardCode($code), $hardName, 'Raids', 'Win this dungeon on Hard.', 1, (int) ($hardDate !== null), $hardDate, $boss['dungeon'], 'Hard');
            }
            $count = count(self::RAID_NAMES);
            $add('normal-dungeons', 'Dungeon Delver', 'Raids', 'Clear every dungeon raid on Normal.', $count, count($normal), $normal === [] ? null : max($normal));
            $add('first-hard', 'Against the Odds', 'Raids', 'Clear any dungeon raid on Hard.', 1, count($hard), $hard === [] ? null : min($hard));
            $add('hard-dungeons', 'Conqueror of the Deep', 'Raids', 'Clear every dungeon raid on Hard.', $count, count($hard), $hard === [] ? null : max($hard));
            $siegeDate = $wins[SiegeCatalog::CODE] ?? null;
            $add('crown-fallen-iron-earned', 'Crown Fallen, Iron Earned', 'Siege', 'Conquer the Iron Crown and defeat the Iron Sovereign.', 1, (int) ($siegeDate !== null), $siegeDate);
            // Survival achievements are awarded at settlement through recordSurvival().
            $add('back-together', self::SURVIVAL['back-together'], 'Quests', 'Win a Hard quest with all four adventurers surviving.', 1, 0);
            $add('eight-strong', self::SURVIVAL['eight-strong'], 'Raids', 'Win a Hard raid with all eight adventurers surviving.', 1, 0);
        }
        if ($category === null || $category === 'Workshop') {
            $processed = [];
            $legendary = null;
            $needsRefined = ! isset($earned['refined']);
            $needsMasterwork = ! isset($earned['masterwork']);
            if ($needsRefined || $needsMasterwork) {
                foreach ($guild->workshopJobs()->whereNotNull('completed_at')->orderBy('completed_at')->cursor() as $job) {
                    $output = $job->output;
                    if ($needsMasterwork && ($output['item']['rarity'] ?? null) === 'legendary') {
                        $legendary ??= $job->completed_at->toDateTimeString();
                    }
                    if ($needsRefined) {
                        $material = $output['material_code'] ?? '';
                        foreach (['ingot', 'plank', 'leather', 'cloth'] as $kind) {
                            if (str_starts_with($material, 'forge-') && str_ends_with($material, "-$kind")) {
                                $processed[$kind] ??= $job->completed_at->toDateTimeString();
                            }
                        }
                    }
                    if ((! $needsRefined || count($processed) === 4) && (! $needsMasterwork || $legendary !== null)) {
                        break;
                    }
                }
            }
            $add('refined', 'From Raw to Refined', 'Workshop', 'Process metal, wood, leather, and fiber at least once each.', 4, count($processed), $processed === [] ? null : max($processed));
            $add('masterwork', 'Masterwork', 'Workshop', 'Finish crafting a Legendary item.', 1, (int) ($legendary !== null), $legendary);
        }
        if ($category === null || $category === 'Research') {
            $ranks = $guild->effectiveResearchRanks();
            $add('first-discovery', 'The First Discovery', 'Research', 'Complete any research project at Rank I.', 1, count($ranks));
            $add('guild-scholar', 'Guild Scholar', 'Research', 'Complete five projects at Rank III.', 5, count(array_filter($ranks, static fn (int $rank): bool => $rank === 3)));
        }

        return ['achievements' => $achievements, 'new' => $new];
    }

    public function recordSurvival(Guild $guild, string $code, CarbonImmutable $date): void
    {
        if (DB::table('guild_achievements')->insertOrIgnore(['guild_id' => $guild->id, 'code' => $code, 'earned_at' => $date->toDateTimeString()]) > 0) {
            GameNotification::send($guild, "achievement:$code", NotificationSection::Achievements, 'Achievement Unlocked',
                self::SURVIVAL[$code], '/guild/hall?tab=achievements');
        }
    }

    public function selectTitle(Guild $guild, ?string $code): void
    {
        if ($code !== null && (! isset(self::TITLES[$code]) || ! DB::table('guild_achievements')
            ->where('guild_id', $guild->id)->where('code', $code)->exists())) {
            throw ValidationException::withMessages(['code' => 'Earn this title before displaying it.']);
        }
        $guild->forceFill(['achievement_title' => $code])->save();
    }

    public static function title(?string $code): ?string
    {
        return self::TITLES[$code] ?? null;
    }
}
