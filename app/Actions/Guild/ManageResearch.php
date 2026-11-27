<?php

namespace App\Actions\Guild;

use App\Game\Guild\GuildConflict;
use App\Game\Guild\ResearchCatalog;
use App\Models\Guild;
use Illuminate\Support\Facades\DB;

final class ManageResearch
{
    public function __construct(private UpgradeHall $upgrades, private TrackAchievements $achievements) {}

    public function board(Guild $guild): array
    {
        $guild = $this->upgrades->completeDue($this->completeDue($guild));
        $ranks = $guild->effectiveResearchRanks();
        $projects = [];
        foreach (ResearchCatalog::PROJECTS as $code => [$name, $description, $effects]) {
            $rank = $ranks[$code] ?? 0;
            $projects[] = [
                'code' => $code, 'name' => $name, 'description' => $description,
                'rank' => $rank, 'effect' => $effects[$rank - 1] ?? null,
                'next' => $rank < 3 ? ResearchCatalog::rank($code, $rank + 1) : null,
            ];
        }

        return ['hall_level' => $guild->hall_level, 'gold' => $guild->gold, 'active' => $guild->hallSummary()['research_in_progress'], 'projects' => $projects];
    }

    public function start(Guild $guild, string $code, int $rank): void
    {
        DB::transaction(function () use ($guild, $code, $rank): void {
            $guild = $this->upgrades->completeDue(Guild::query()->lockForUpdate()->findOrFail($guild->id));
            $this->settle($guild);
            if ($guild->research_project === $code && ($guild->effectiveResearchRanks()[$code] ?? 0) + 1 === $rank) {
                return;
            }
            if ($guild->research_project !== null) {
                throw new GuildConflict('research_busy', 'One project can be researched at a time.');
            }
            if (($guild->effectiveResearchRanks()[$code] ?? 0) + 1 !== $rank) {
                throw new GuildConflict('research_rank_unavailable', 'Research ranks must be completed in order.');
            }
            $spec = ResearchCatalog::rank($code, $rank);
            if ($guild->hall_level < $spec['hall_level']) {
                throw new GuildConflict('research_locked', 'Upgrade the Guild Hall to unlock this research rank.');
            }
            if ($guild->gold < $spec['gold']) {
                throw new GuildConflict('insufficient_gold', 'The guild cannot afford this research.');
            }
            $guild->forceFill([
                'gold' => $guild->gold - $spec['gold'],
                'research_project' => $code,
                'research_due_at' => now('UTC')->addSeconds($spec['seconds']),
            ])->save();
            $guild->recordActivity('research_started', 'Research began on '.ResearchCatalog::PROJECTS[$code][0]." (Rank $rank).");
        }, 3);
    }

    public function completeDue(Guild $guild): Guild
    {
        if ($guild->research_project === null || ($guild->research_due_at?->isFuture()
            && isset(ResearchCatalog::PROJECTS[ResearchCatalog::currentCode($guild->research_project)]))) {
            return $guild;
        }

        return DB::transaction(function () use ($guild): Guild {
            $guild = Guild::query()->lockForUpdate()->findOrFail($guild->id);
            $this->settle($guild);

            return $guild;
        }, 3);
    }

    private function settle(Guild $guild): void
    {
        if ($guild->research_project === null) {
            return;
        }
        $previousCode = $guild->research_project;
        $code = ResearchCatalog::currentCode($previousCode);
        if (! isset(ResearchCatalog::PROJECTS[$code])) {
            $refund = ResearchCatalog::retiredRefund($previousCode, ($guild->research_ranks[$previousCode] ?? 0) + 1);
            $guild->forceFill(['gold' => $guild->gold + $refund, 'research_project' => null, 'research_due_at' => null])->save();
            $guild->recordActivity('research_cancelled', "A retired research project was cancelled and $refund gold repaid.");

            return;
        }
        if ($guild->research_due_at === null || $guild->research_due_at->isFuture()) {
            return;
        }
        $ranks = $guild->effectiveResearchRanks();
        $guild->forceFill(['research_ranks' => $ranks, 'research_project' => null, 'research_due_at' => null])->save();
        $guild->recordActivity('research_completed', ResearchCatalog::PROJECTS[$code][0]." reached Rank {$ranks[$code]}.");
        GuildNotifications::send($guild, "research:$code:{$ranks[$code]}", 'hall', 'Research Complete',
            ResearchCatalog::PROJECTS[$code][0]." reached Rank {$ranks[$code]}.", '/guild/hall?tab=research');
        $this->achievements->board($guild, 'Research');
    }
}
