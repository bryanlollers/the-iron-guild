<?php

namespace App\Actions\Notifications;

use App\Models\Guild;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

final class GameNotification
{
    public static function send(Guild $guild, string $key, NotificationSection $section, string $title, string $message, string $destination, ?CarbonImmutable $availableAt = null): void
    {
        DB::table('guild_notifications')->insertOrIgnore([
            'guild_id' => $guild->id, 'event_key' => $key, 'section' => $section->value,
            'title' => $title, 'message' => $message, 'destination' => $destination,
            'available_at' => ($availableAt ?? now('UTC'))->toDateTimeString(),
        ]);
    }

    public static function wasSent(Guild $guild, string $key): bool
    {
        return DB::table('guild_notifications')->where('guild_id', $guild->id)->where('event_key', $key)->exists();
    }

    public function inbox(Guild $guild): array
    {
        $throughAt = now('UTC')->toDateTimeString();
        $available = $this->available($guild, $throughAt);
        $throughId = (string) ($available->max('id') ?? 0);
        $available->where('id', '<=', $throughId);
        $items = (clone $available)->orderByRaw('CASE WHEN read_at IS NULL THEN 0 ELSE 1 END')
            ->orderByDesc('available_at')->orderByDesc('id')->limit(25)
            ->get(['id', 'section', 'title', 'message', 'destination', 'read_at'])
            ->map(static fn (object $item): array => [
                'id' => (string) $item->id, 'section' => $item->section, 'title' => $item->title,
                'message' => $item->message, 'destination' => $item->destination,
                'read' => $item->read_at !== null,
            ]);
        $unread = (clone $available)->whereNull('read_at')->groupBy('section')->selectRaw('section, COUNT(*) AS unread')
            ->pluck('unread', 'section')->map(static fn ($count): int => (int) $count);

        return [
            'items' => $items, 'unread' => (object) $unread->all(),
            'through_id' => $throughId,
            'through_at' => $throughAt,
        ];
    }

    /** @param list<NotificationSection>|null $sections */
    public function markRead(Guild $guild, ?string $id, ?string $throughId, ?string $throughAt, ?array $sections = null): void
    {
        $query = $this->available($guild, now('UTC')->toDateTimeString())->whereNull('read_at');
        if ($id !== null) {
            $query->where('id', $id);
        } else {
            $query->where('id', '<=', $throughId)->where('available_at', '<=', $throughAt);
            if ($sections !== null) {
                $query->whereIn('section', array_map(static fn (NotificationSection $section): string => $section->value, $sections));
            }
        }
        $query->update(['read_at' => now('UTC')]);
    }

    private function available(Guild $guild, string $throughAt): Builder
    {
        return DB::table('guild_notifications')->where('guild_id', $guild->id)
            ->where('available_at', '<=', $throughAt);
    }
}
