<?php

namespace App\Actions\Expeditions;

use App\Game\Guild\GuildConflict;
use App\Models\Expedition;
use App\Models\Guild;
use App\Models\ItemDefinition;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Collection;

/** Reads of a settled expedition's historical record: its journal and its replay. */
final class ReadExpeditionRecord
{
    /**
     * The journal is available once the expedition has settled.
     *
     * @return array{expedition: Expedition, definitions: Collection<string, ItemDefinition>}
     */
    public function journal(Guild $guild, string $id): array
    {
        $expedition = $guild->expeditions()->currentRuleset()->with('journal')->findOrFail($id);
        if ($expedition->status === Expedition::PENDING) {
            throw new GuildConflict('journal_pending', 'The journal will be available after settlement.');
        }

        return [
            'expedition' => $expedition,
            'definitions' => ItemDefinition::whereKey($expedition->rewardItemCodes())->get()->keyBy('code'),
        ];
    }

    /** A replay exists only for completed expeditions whose journal recorded one. */
    public function replay(Guild $guild, string $id): array
    {
        $expedition = $guild->expeditions()->currentRuleset()->with('journal')->findOrFail($id);
        $replay = $expedition->journal?->replay;
        if ($expedition->status !== Expedition::COMPLETED || $replay === null) {
            throw (new ModelNotFoundException)->setModel(Expedition::class, [$id]);
        }

        return $replay;
    }
}
