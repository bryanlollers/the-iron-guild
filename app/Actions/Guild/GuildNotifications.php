<?php

namespace App\Actions\Guild;

use App\Game\Guild\GuildHall;
use App\Models\Guild;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class GuildNotifications
{
    public static function send(Guild $guild, string $key, string $section, string $title, string $message, string $destination, ?CarbonImmutable $availableAt = null): void
    {
        DB::table('guild_notifications')->insertOrIgnore([
            'guild_id' => $guild->id, 'event_key' => $key, 'section' => $section,
            'title' => $title, 'message' => $message, 'destination' => $destination,
            'available_at' => ($availableAt ?? now('UTC'))->toDateTimeString(),
        ]);
    }

    public function inbox(Guild $guild): array
    {
        $this->checkHallReadiness($guild);
        $available = $this->available($guild);
        $items = (clone $available)->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('available_at')->orderByDesc('id')->limit(25)
            ->get(['id', 'section', 'title', 'message', 'destination', 'read_at'])
            ->map(static fn (object $item): array => [
                'id' => (string) $item->id, 'section' => $item->section === 'crafting' ? 'workshop' : $item->section, 'title' => $item->title,
                'message' => $item->message, 'destination' => preg_replace('~^/crafting(?=\?|$)~', '/workshop', $item->destination),
                'read' => $item->read_at !== null,
            ]);
        $unread = (clone $available)->whereNull('read_at')->groupBy('section')->selectRaw('section, COUNT(*) AS unread')
            ->pluck('unread', 'section')->map(static fn ($count): int => (int) $count);

        if ($unread->has('crafting')) {
            $unread->put('workshop', $unread->get('workshop', 0) + $unread->pull('crafting'));
        }

        // A single cutoff covers both time and ID so newly delivered notices remain unread.
        return [
            'items' => $items, 'unread' => (object) $unread->all(),
            'through_id' => (string) ($available->max('id') ?? 0),
            'through_at' => now('UTC')->toDateTimeString(),
        ];
    }

    public function markRead(Guild $guild, ?string $id, ?string $throughId, ?string $throughAt, ?array $sections = null): void
    {
        $query = $this->available($guild)->whereNull('read_at');
        if ($id !== null) {
            $query->where('id', $id);
        } else {
            $query->where('id', '<=', $throughId)->where('available_at', '<=', $throughAt);
            if ($sections !== null) {
                if (in_array('workshop', $sections, true)) {
                    $sections[] = 'crafting';
                }
                $query->whereIn('section', $sections);
            }
        }
        $query->update(['read_at' => now('UTC')]);
    }

    private function available(Guild $guild): Builder
    {
        return DB::table('guild_notifications')->where('guild_id', $guild->id)
            ->where('available_at', '<=', now('UTC')->toDateTimeString());
    }

    private function checkHallReadiness(Guild $guild): void
    {
        if ($guild->hall_upgrade_due_at !== null || $guild->hall_level >= GuildHall::MAX_LEVEL) {
            return;
        }
        $target = $guild->hall_level + 1;
        $key = "hall-ready:$target";
        if (DB::table('guild_notifications')->where('guild_id', $guild->id)->where('event_key', $key)->exists()) {
            return;
        }
        $upgrade = $guild->hallSummary()['next_upgrade'];
        if ($upgrade !== null && $guild->gold >= $upgrade['cost_gold']
            && array_all($upgrade['requirements'], static fn (array $requirement): bool => $requirement['met'])) {
            self::send($guild, $key, 'hall', 'Guild Hall Upgrade Ready', "All requirements for Level $target are met.", '/guild/hall');
        }
    }
}
