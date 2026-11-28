<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const RANK_COSTS = [1 => 2200, 2 => 11500, 3 => 32000];

    public function up(): void
    {
        $this->replaceResearch('hall_time', 'raid_appraisal', 'Supply Routes', 'Raid Appraisal');
    }

    public function down(): void
    {
        $this->replaceResearch('raid_appraisal', 'hall_time', 'Raid Appraisal', 'Supply Routes');
    }

    private function replaceResearch(string $from, string $to, string $oldName, string $newName): void
    {
        DB::transaction(function () use ($from, $to, $oldName, $newName): void {
            DB::table('guilds')
                ->where(fn (Builder $query): Builder => $query->where('research_project', $from)->orWhereJsonContainsKey("research_ranks->$from"))
                ->select('id', 'gold', 'research_project', 'research_ranks')
                ->lockForUpdate()
                ->chunkById(200, function ($guilds) use ($from, $to): void {
                    foreach ($guilds as $guild) {
                        $this->replaceGuildResearch($guild, $from, $to);
                    }
                });

            foreach (array_keys(self::RANK_COSTS) as $rank) {
                DB::table('guild_activities')->where('kind', 'research_started')
                    ->where('description', "Research began on $oldName (Rank $rank).")
                    ->update(['description' => "Research began on $newName (Rank $rank)."]);
                $completed = "$newName reached Rank $rank.";
                DB::table('guild_activities')->where('kind', 'research_completed')
                    ->where('description', "$oldName reached Rank $rank.")
                    ->update(['description' => $completed]);
                $this->replaceNotifications("research:$from:$rank", "research:$to:$rank", $completed);
            }
        }, 3);
    }

    private function replaceGuildResearch(object $guild, string $from, string $to): void
    {
        $ranks = json_decode($guild->research_ranks ?? 'null', true, flags: JSON_THROW_ON_ERROR) ?? [];
        $oldRank = $ranks[$from] ?? 0;
        $newRank = $ranks[$to] ?? 0;
        $updates = [];
        if (array_key_exists($from, $ranks)) {
            if ($oldRank > $newRank) {
                $ranks[$to] = $oldRank;
            }
            unset($ranks[$from]);
            $updates['research_ranks'] = json_encode((object) $ranks, JSON_THROW_ON_ERROR);
        }
        if ($guild->research_project === $from) {
            $updates['research_project'] = $to;
            if ($newRank > $oldRank) {
                // The replacement rank was already completed, so refund the duplicate research.
                $updates['research_project'] = null;
                $updates['research_due_at'] = null;
                $updates['gold'] = $guild->gold + self::RANK_COSTS[$oldRank + 1];
            }
        }
        DB::table('guilds')->where('id', $guild->id)->update($updates);
    }

    private function replaceNotifications(string $from, string $to, string $message): void
    {
        DB::table('guild_notifications')->where('event_key', $from)->select('id', 'guild_id')
            ->chunkById(200, function ($notifications) use ($to, $message): void {
                foreach ($notifications as $notification) {
                    $legacy = DB::table('guild_notifications')->where('id', $notification->id);
                    if (DB::table('guild_notifications')->where('guild_id', $notification->guild_id)->where('event_key', $to)->exists()) {
                        $legacy->delete();

                        continue;
                    }
                    $legacy->update(['event_key' => $to, 'message' => $message]);
                }
            });
    }
};
